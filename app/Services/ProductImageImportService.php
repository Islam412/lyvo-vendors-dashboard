<?php

namespace App\Services;

use App\Jobs\DownloadProductImageJob;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductImageImport;
use App\Models\ProductImportChange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Queues, downloads and attaches product images imported from spreadsheets.
 *
 * Downloads never block the product import itself. Every URL is tracked in
 * product_image_imports and retried with a fixed backoff until it either
 * succeeds or reaches the final failed state.
 */
class ProductImageImportService
{
    /**
     * Maximum image size in bytes (4 MB) to match the manual upload rule.
     */
    public const MAX_IMAGE_BYTES = 4096 * 1024;

    protected $history;

    public function __construct(?ProductImportHistoryService $history = null)
    {
        $this->history = $history ?: app(ProductImportHistoryService::class);
    }

    /**
     * Queue every image URL for a product, preserving the URL order as position.
     *
     * Position 0 is the primary candidate; later positions are gallery images.
     * Duplicate URLs inside the same product are ignored.
     *
     * @param  array<int, string>  $urls
     * @return array<int, ProductImageImport>
     */
    public function queueForProduct(Product $product, array $urls, ?int $productImportId = null): array
    {
        $urls = $this->normalizeUrls($urls);
        $queued = [];

        if (!$urls) {
            return $queued;
        }

        $existingImages = $product->images()
            ->whereNotNull('source_url')
            ->get(['id', 'source_url'])
            ->keyBy(function (ProductImage $image) {
                return ProductImageImport::urlHash($image->source_url);
            });

        foreach ($urls as $position => $url) {
            $hash = ProductImageImport::urlHash($url);
            $record = ProductImageImport::where('product_id', $product->id)
                ->where('url_hash', $hash)
                ->first();

            if ($record && $record->isCompleted()) {
                $existingImage = $existingImages->get($hash);

                if ($existingImage) {
                    $record->product_import_id = $productImportId;
                    $record->position = $position;
                    $record->save();

                    if ($position === 0 && !(bool) $existingImage->is_primary) {
                        $this->promoteExistingImage($product, $existingImage, $record);
                        $this->refreshImportSnapshot($record, Product::find($product->id) ?: $product);
                    }

                    continue;
                }

                // The completed image is no longer attached to the product;
                // queue it again below.
            }

            $existingImage = $existingImages->get($hash);

            if ($existingImage && !$record) {
                // The image is already attached (manual upload or earlier import).
                continue;
            }

            if ($existingImage && $record) {
                $record->product_image_id = $existingImage->id;
                $record->product_import_id = $productImportId;
                $record->position = $position;
                $record->status = ProductImageImport::STATUS_COMPLETED;
                $record->last_error = null;
                $record->next_retry_at = null;
                $record->completed_at = now();
                $record->save();

                continue;
            }

            if ($record) {
                // Failed or stale record for the same URL: start again.
                $record->source_url = $url;
                $record->product_import_id = $productImportId;
                $record->position = $position;
                $record->status = ProductImageImport::STATUS_PENDING;
                $record->attempts = 0;
                $record->last_error = null;
                $record->next_retry_at = null;
                $record->last_attempt_at = null;
                $record->completed_at = null;
                $record->save();
            } else {
                $record = ProductImageImport::create([
                    'product_id'        => $product->id,
                    'product_import_id' => $productImportId,
                    'source_url'        => $url,
                    'url_hash'          => $hash,
                    'position'          => $position,
                    'status'            => ProductImageImport::STATUS_PENDING,
                    'attempts'          => 0,
                ]);
            }

            DownloadProductImageJob::dispatch($record->id);
            $queued[] = $record;
        }

        return $queued;
    }

    /**
     * Attempt to download and attach one image import record.
     */
    public function process(ProductImageImport $record): void
    {
        $record->refresh();

        if ($record->isCompleted()) {
            return;
        }

        $product = $record->product;

        if (!$product) {
            return;
        }

        $import = $record->productImport;

        if ($import && $import->isRolledBack()) {
            $record->status = ProductImageImport::STATUS_FAILED;
            $record->last_error = trans('admin.Import was rolled back');
            $record->next_retry_at = null;
            $record->save();

            return;
        }

        $record->attempts = (int) $record->attempts + 1;
        $record->status = ProductImageImport::STATUS_PROCESSING;
        $record->last_attempt_at = now();
        $record->next_retry_at = null;
        $record->save();

        try {
            $image = $this->downloadAndAttach($product, $record);

            $record->product_image_id = $image ? $image->id : null;
            $record->status = ProductImageImport::STATUS_COMPLETED;
            $record->last_error = null;
            $record->next_retry_at = null;
            $record->completed_at = now();
            $record->save();

            $fresh = Product::find($product->id) ?: $product;
            $this->refreshImportSnapshot($record, $fresh);
        } catch (\Throwable $e) {
            $record->last_error = $e->getMessage() ?: trans('admin.Unable to download the image');

            if ($record->attempts >= ProductImageImport::MAX_ATTEMPTS) {
                $record->status = ProductImageImport::STATUS_FAILED;
                $record->next_retry_at = null;
                $record->save();

                return;
            }

            $delay = (int) (ProductImageImport::RETRY_DELAYS_MINUTES[max(0, $record->attempts - 1)] ?? 1);
            $record->status = ProductImageImport::STATUS_PENDING;
            $record->next_retry_at = now()->addMinutes($delay);
            $record->save();

            DownloadProductImageJob::dispatch($record->id)->delay($record->next_retry_at);
        }
    }

    /**
     * Manual retry: reset attempts and re-dispatch a failed image import.
     */
    public function retry(ProductImageImport $record): bool
    {
        if (!$record->isFailed()) {
            return false;
        }

        $record->status = ProductImageImport::STATUS_PENDING;
        $record->attempts = 0;
        $record->last_error = null;
        $record->next_retry_at = null;
        $record->last_attempt_at = null;
        $record->completed_at = null;
        $record->save();

        DownloadProductImageJob::dispatch($record->id);

        return true;
    }

    /**
     * @param  iterable<ProductImageImport>  $records
     */
    public function retryMany(iterable $records): int
    {
        $count = 0;

        foreach ($records as $record) {
            if ($this->retry($record)) {
                $count++;
            }
        }

        return $count;
    }

    public function retryForProduct(Product $product): int
    {
        return $this->retryMany(
            $product->imageImports()
                ->where('status', ProductImageImport::STATUS_FAILED)
                ->get()
        );
    }

    /**
     * Download the image and attach it to the product as primary or gallery.
     */
    protected function downloadAndAttach(Product $product, ProductImageImport $record): ?ProductImage
    {
        $url = trim((string) $record->source_url);

        if (!$this->isSafeImageUrl($url)) {
            throw new RuntimeException(trans('admin.Invalid or unsafe image URL'));
        }

        $existing = $product->images()->where('source_url', $url)->first();

        if ($existing) {
            return $this->handleExistingImage($product, $existing, $record);
        }

        $response = Http::timeout(20)->get($url);

        if (!$response->successful()) {
            throw new RuntimeException(trans('admin.Unable to download the image'));
        }

        $effectiveUri = $response->effectiveUri();

        if ($effectiveUri && !$this->isSafeImageUrl((string) $effectiveUri)) {
            throw new RuntimeException(trans('admin.Invalid or unsafe image URL'));
        }

        $body = $response->body();

        if (strlen($body) > self::MAX_IMAGE_BYTES) {
            throw new RuntimeException(trans('admin.Image is too large'));
        }

        $info = @getimagesizefromstring($body);

        if (!$info || empty($info[2])) {
            throw new RuntimeException(trans('admin.Invalid image file'));
        }

        $extensions = [
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG  => 'png',
            IMAGETYPE_GIF  => 'gif',
            IMAGETYPE_BMP  => 'bmp',
        ];

        if (defined('IMAGETYPE_WEBP')) {
            $extensions[IMAGETYPE_WEBP] = 'webp';
        }

        if (!isset($extensions[$info[2]])) {
            throw new RuntimeException(trans('admin.Unsupported image type'));
        }

        $extension = $extensions[$info[2]];
        $mimeType = image_type_to_mime_type($info[2]);
        $originalName = basename((string) parse_url($url, PHP_URL_PATH)) ?: 'image.' . $extension;

        return DB::transaction(function () use ($product, $record, $url, $body, $info, $extension, $mimeType, $originalName) {
            $lockedProduct = Product::whereKey($product->id)->lockForUpdate()->first();

            if (!$lockedProduct) {
                throw new RuntimeException(trans('admin.Product no longer exists'));
            }

            $existing = $lockedProduct->images()->where('source_url', $url)->first();

            if ($existing) {
                return $this->handleExistingImage($lockedProduct, $existing, $record);
            }

            $attributes = [
                'original_name' => $originalName,
                'mime_type'     => $mimeType,
                'size'          => strlen($body),
                'source_url'    => $url,
            ];

            if ((int) $record->position === 0) {
                return $this->attachPrimary(
                    $lockedProduct,
                    $record,
                    $url,
                    $body,
                    $extension,
                    $attributes
                );
            }

            return $this->attachGallery(
                $lockedProduct,
                $url,
                $body,
                $extension,
                $attributes
            );
        });
    }

    protected function handleExistingImage(Product $product, ProductImage $existing, ProductImageImport $record): ProductImage
    {
        $isPrimary = (bool) $existing->is_primary;

        if ((int) $record->position === 0 && !$isPrimary) {
            return $this->promoteExistingImage($product, $existing, $record);
        }

        if (!$isPrimary && !$product->images()->where('is_primary', true)->exists()) {
            return $this->promoteExistingImage($product, $existing, $record);
        }

        if ($isPrimary && trim((string) $product->image) === '') {
            $product->image = $existing->path;
            $product->save();
        }

        return $existing;
    }

    protected function promoteExistingImage(Product $product, ProductImage $existing, ProductImageImport $record): ProductImage
    {
        $primary = $product->images()->where('is_primary', true)->first();

        if ($primary && (int) $primary->id === (int) $existing->id) {
            $product->image = $existing->path;
            $product->save();

            return $existing;
        }

        if ($primary) {
            if ($this->isSameImportImage($primary, $record)) {
                $primary->is_primary = false;
                $primary->sort_order = (int) $product->images()->max('sort_order') + 1;
                $primary->save();
            } else {
                $oldPath = $primary->path;
                $primary->delete();

                if ($oldPath && $oldPath !== $existing->path) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
        }

        $existing->is_primary = true;
        $existing->sort_order = 0;
        $existing->save();

        $product->image = $existing->path;
        $product->save();

        return $existing;
    }

    protected function attachPrimary(
        Product $product,
        ProductImageImport $record,
        string $url,
        string $body,
        string $extension,
        array $attributes
    ): ProductImage {
        $primary = $product->images()->where('is_primary', true)->first();

        if ($primary && trim((string) $primary->source_url) === $url) {
            return $this->handleExistingImage($product, $primary, $record);
        }

        if ($primary && $this->isSameImportImage($primary, $record)) {
            // A gallery image from the same import arrived first; demote it
            // instead of deleting its file.
            $primary->is_primary = false;
            $primary->sort_order = (int) $product->images()->max('sort_order') + 1;
            $primary->save();
            $primary = null;
        }

        $oldPath = $primary ? $primary->path : null;
        $path = ProductImageNaming::path($product->sku, $extension, $oldPath);

        Storage::disk('public')->put($path, $body);

        $attributes = array_merge($attributes, [
            'path'       => $path,
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        if ($primary) {
            if ($oldPath && $oldPath !== $path) {
                Storage::disk('public')->delete($oldPath);
            }

            $primary->update($attributes);
            $image = $primary->fresh();
        } else {
            $image = $product->images()->create($attributes);
        }

        $product->image = $path;
        $product->save();

        return $image;
    }

    protected function attachGallery(
        Product $product,
        string $url,
        string $body,
        string $extension,
        array $attributes
    ): ProductImage {
        $isPrimary = !$product->images()->where('is_primary', true)->exists();

        // Gallery images start at SKU_1 so the primary keeps the plain SKU name.
        $path = ProductImageNaming::path($product->sku, $extension, null, 1);

        Storage::disk('public')->put($path, $body);

        $sort = $isPrimary ? 0 : ((int) $product->images()->max('sort_order') + 1);

        $image = $product->images()->create(array_merge($attributes, [
            'path'       => $path,
            'is_primary' => $isPrimary,
            'sort_order' => $sort,
        ]));

        if ($isPrimary || trim((string) $product->image) === '') {
            $product->image = $path;
            $product->save();
        }

        return $image;
    }

    /**
     * Whether the given image was produced by another record of the same import.
     */
    protected function isSameImportImage(ProductImage $image, ProductImageImport $record): bool
    {
        if (!$record->product_import_id) {
            return false;
        }

        return ProductImageImport::where('product_id', $record->product_id)
            ->where('product_import_id', $record->product_import_id)
            ->where('product_image_id', $image->id)
            ->where('id', '!=', $record->id)
            ->exists();
    }

    /**
     * Refresh the import change snapshot after an async image was attached so
     * rollback checks do not treat the import's own image as a manual edit.
     */
    protected function refreshImportSnapshot(ProductImageImport $record, Product $product): void
    {
        if (!$record->product_import_id) {
            return;
        }

        $change = ProductImportChange::where('product_import_id', $record->product_import_id)
            ->where('product_id', $product->id)
            ->first();

        if (!$change) {
            return;
        }

        $after = (array) $change->after;
        $current = $this->history->snapshotProduct($product);

        if (!isset($after['product']) || !is_array($after['product'])) {
            $after['product'] = [];
        }

        $after['product']['image'] = $current['product']['image'] ?? null;
        $after['images'] = $current['images'] ?? [];

        try {
            $change->after = $after;
            $change->after_hash = $this->history->hashSnapshot($after);
            $change->save();
        } catch (\Throwable $e) {
            Log::warning('Unable to refresh product import snapshot after image download: ' . $e->getMessage(), [
                'product_image_import_id' => $record->id,
                'product_import_id'       => $record->product_import_id,
                'product_id'              => $product->id,
            ]);
        }
    }

    /**
     * @param  array<int, mixed>  $urls
     * @return array<int, string>
     */
    protected function normalizeUrls(array $urls): array
    {
        $clean = [];

        foreach ($urls as $url) {
            if (is_array($url)) {
                foreach ($this->normalizeUrls($url) as $nested) {
                    $clean[] = $nested;
                }

                continue;
            }

            $url = trim((string) $url);

            if ($url === '') {
                continue;
            }

            $clean[] = $url;
        }

        return array_values(array_unique($clean));
    }

    /**
     * Only allow public http(s) URLs to reduce SSRF risk.
     */
    public function isSafeImageUrl($url): bool
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if (in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)) {
            return false;
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);

        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        return (bool) filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }
}
