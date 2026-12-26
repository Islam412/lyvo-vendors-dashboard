<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProductImageUploadService
{
    protected $ActivityLogsService;
    protected $ProductExternalUploadService;

    public function __construct(
        ActivityLogsService $ActivityLogsService,
        ?ProductExternalUploadService $ProductExternalUploadService = null
    ) {
        $this->ActivityLogsService = $ActivityLogsService;
        $this->ProductExternalUploadService = $ProductExternalUploadService
            ?: app(ProductExternalUploadService::class);
    }

    /**
     * Attach uploaded image files to products by matching the file name with the product SKU.
     *
     * Supported file names:
     *   - SKU.jpg
     *   - SKU_1.jpg, SKU_2.jpg ...
     *   - SKU-1.jpg, SKU-2.jpg ...
     *
     * @param  array  $files
     * @param  int    $vendorId
     * @param  User   $user
     * @return array
     */
    public function upload(array $files, $vendorId, User $user)
    {
        $summary = [
            'total'    => count($files),
            'uploaded' => 0,
            'failed'   => 0,
            'results'  => [],
        ];

        $products = Product::where('vendor_id', $vendorId)
            ->whereNotNull('sku')
            ->get()
            ->keyBy(function (Product $product) {
                return mb_strtolower($product->sku, 'UTF-8');
            })
            ->all();

        $groups = [];
        $failed = [];

        foreach ($files as $file) {
            if (!$file) {
                continue;
            }

            $originalName = $file->getClientOriginalName();
            $resolved = $this->resolveSku($originalName, $products);

            if (!$resolved) {
                $failed[] = [
                    'file'    => $originalName,
                    'status'  => 'failed',
                    'product' => null,
                    'sku'     => pathinfo($originalName, PATHINFO_FILENAME),
                    'message' => trans('admin.SKU not found'),
                ];

                continue;
            }

            $productId = $resolved['product']->id;

            $groups[$productId][] = [
                'file'   => $file,
                'name'   => $originalName,
                'suffix' => $resolved['suffix'],
                'product'=> $resolved['product'],
            ];
        }

        foreach ($failed as $failure) {
            $summary['failed']++;
            $summary['results'][] = $failure;
        }

        foreach ($groups as $productId => $entries) {
            $product = $entries[0]['product'];

            usort($entries, function ($a, $b) {
                if ($a['suffix'] === $b['suffix']) {
                    return strcmp($a['name'], $b['name']);
                }

                return $a['suffix'] <=> $b['suffix'];
            });

            try {
                DB::transaction(function () use ($product, $entries, &$summary) {
                    $hasPrimary = $product->images()->where('is_primary', true)->exists();
                    $sort = (int) $product->images()->max('sort_order') + 1;

                    foreach ($entries as $entry) {
                        $file = $entry['file'];
                        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension();
                        $path = ProductImageNaming::path($product->sku, $extension);

                        $file->storeAs(ProductImageNaming::DIRECTORY, basename($path), 'public');

                        $image = $product->images()->create([
                            'path'          => $path,
                            'original_name' => $entry['name'],
                            'mime_type'     => $file->getMimeType(),
                            'size'          => $file->getSize(),
                            'is_primary'    => false,
                            'sort_order'    => $sort++,
                        ]);

                        if (!$hasPrimary) {
                            $image->is_primary = true;
                            $image->save();

                            $product->image = $path;
                            $product->save();

                            $hasPrimary = true;
                        }

                        $summary['uploaded']++;
                        $summary['results'][] = [
                            'file'    => $entry['name'],
                            'status'  => 'success',
                            'product' => $product->title,
                            'sku'     => $product->sku,
                            'message' => trans('admin.Image uploaded successfully'),
                        ];
                    }
                });
            } catch (\Throwable $e) {
                foreach ($entries as $entry) {
                    $summary['failed']++;
                    $summary['results'][] = [
                        'file'    => $entry['name'],
                        'status'  => 'failed',
                        'product' => $product->title,
                        'sku'     => $product->sku,
                        'message' => $e->getMessage(),
                    ];
                }

                continue;
            }

            $this->log($productId, 'update');

            // Vendor-uploaded product images must reach the external system too.
            if ($user->isVendor()) {
                $product->refresh();
                $this->ProductExternalUploadService->markPending(
                    $product,
                    $this->ProductExternalUploadService->resolveVendorAction($product),
                    ['images'],
                    $user
                );
            }
        }

        return $summary;
    }

    /**
     * Try to resolve a product from the uploaded file name.
     */
    private function resolveSku($filename, array $products)
    {
        $base = trim(pathinfo($filename, PATHINFO_FILENAME));

        if ($base === '') {
            return null;
        }

        $candidates = [[$base, 0]];

        // Handle SKU_1 / SKU-1 style names for multiple images of the same product.
        if (preg_match('/^(.+?)[_-](\d+)$/', $base, $matches)) {
            $candidates[] = [trim($matches[1]), (int) $matches[2]];
        }

        foreach ($candidates as $candidate) {
            [$sku, $suffix] = $candidate;
            $key = mb_strtolower($sku, 'UTF-8');

            if (isset($products[$key])) {
                return [
                    'product' => $products[$key],
                    'suffix'  => $suffix,
                ];
            }
        }

        return null;
    }

    private function log($id, $description)
    {
        $this->ActivityLogsService->insert([
            'subject_id'   => $id,
            'subject_type' => 'App\Models\Product',
            'description'  => $description,
            'causer_id'    => auth('user')->user()->id,
            'causer_type'  => 'App\Models\User',
            'properties'   => null,
        ]);
    }
}
