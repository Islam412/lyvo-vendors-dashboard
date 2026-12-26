<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImportChange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Captures before/after snapshots for products touched by an import and
 * knows how to restore or delete them during a rollback.
 */
class ProductImportHistoryService
{
    /**
     * Full snapshot of a product and its related records.
     */
    public function snapshotProduct(Product $product): array
    {
        $fresh = Product::find($product->id) ?: $product;

        // Upload-tracking columns are operational state, not imported data;
        // keeping them out of snapshots avoids false rollback conflicts.
        $attributes = $fresh->getAttributes();

        foreach (array_keys($attributes) as $key) {
            if (strpos((string) $key, 'external_upload_') === 0) {
                unset($attributes[$key]);
            }
        }

        return [
            'product'            => $attributes,
            'translations'       => $this->fetchRows('product_translations', $fresh->id),
            'images'             => $this->fetchRows('product_images', $fresh->id),
            'videos'             => $this->fetchRows('product_videos', $fresh->id),
            'collections'        => DB::table('collection_product')
                ->where('product_id', $fresh->id)
                ->orderBy('collection_id')
                ->pluck('collection_id')
                ->map(function ($id) {
                    return (int) $id;
                })
                ->all(),
        ];
    }

    /**
     * Stable hash for comparing the current product state with the state the
     * import left behind.
     */
    public function hashSnapshot(array $snapshot): string
    {
        unset($snapshot['_image_backups']);

        return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Snapshot a product before an import changes it and keep backups of its
     * current image files (the import may overwrite or delete them).
     */
    public function snapshotForChange($importId, Product $product): array
    {
        $snapshot = $this->snapshotProduct($product);
        $snapshot['_image_backups'] = $this->backupImages((int) $importId, $product->id, $snapshot);

        return $snapshot;
    }

    /**
     * Store one change per import/product. When the same product is touched
     * more than once inside the same import, the original before snapshot is
     * kept and only the after state is refreshed.
     */
    public function recordChange($importId, $productId, $rowNumber, $action, ?array $before, array $after)
    {
        $afterHash = $this->hashSnapshot($after);
        $beforeHash = $before ? $this->hashSnapshot($before) : null;

        $existing = ProductImportChange::where('product_import_id', $importId)
            ->where('product_id', $productId)
            ->first();

        if ($existing) {
            $existing->after = $after;
            $existing->after_hash = $afterHash;
            $existing->save();

            return $existing;
        }

        return ProductImportChange::create([
            'product_import_id' => $importId,
            'product_id'        => $productId,
            'row_number'        => (int) $rowNumber,
            'action'            => $action,
            'before'            => $before,
            'after'             => $after,
            'before_hash'       => $beforeHash,
            'after_hash'        => $afterHash,
        ]);
    }

    /**
     * Restore an updated product to the snapshot stored before the import.
     */
    public function restoreUpdatedProduct(Product $product, ProductImportChange $change)
    {
        $before = (array) $change->before;
        $after = (array) $change->after;
        $productId = (int) $product->id;

        $attributes = (array) ($before['product'] ?? []);
        unset($attributes['id']);

        if ($attributes) {
            DB::table('products')->where('id', $productId)->update($attributes);
        }

        $this->replaceRelatedRows('product_translations', $productId, (array) ($before['translations'] ?? []));
        $this->replaceRelatedRows('product_images', $productId, (array) ($before['images'] ?? []));
        $this->replaceRelatedRows('product_videos', $productId, (array) ($before['videos'] ?? []));

        DB::table('collection_product')->where('product_id', $productId)->delete();

        $now = now();

        // `parent_collections` is the legacy snapshot key kept for old imports.
        $collectionIds = (array) ($before['collections'] ?? $before['parent_collections'] ?? []);

        foreach ($collectionIds as $collectionId) {
            DB::table('collection_product')->insert([
                'collection_id' => (int) $collectionId,
                'product_id'    => $productId,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }

        // Put the old image files back before removing files added by the import.
        $this->restoreBackupFiles((array) ($before['_image_backups'] ?? []));
        $this->deleteFilesMissingFromBefore($before, $after);
    }

    /**
     * Permanently delete a product that was created by the import.
     */
    public function deleteCreatedProduct(Product $product, ProductImportChange $change)
    {
        $productId = (int) $product->id;
        $after = (array) $change->after;

        $paths = $this->collectPaths($after);

        $current = $this->snapshotProduct($product);
        $paths = array_merge($paths, $this->collectPaths($current));

        DB::table('collection_product')->where('product_id', $productId)->delete();
        DB::table('product_translations')->where('product_id', $productId)->delete();
        DB::table('product_images')->where('product_id', $productId)->delete();
        DB::table('product_videos')->where('product_id', $productId)->delete();
        DB::table('products')->where('id', $productId)->delete();

        $disk = Storage::disk('public');

        foreach (array_unique($paths) as $path) {
            if ($path && $disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    protected function fetchRows($table, $productId)
    {
        return DB::table($table)
            ->where('product_id', $productId)
            ->orderBy('id')
            ->get()
            ->map(function ($row) {
                return (array) $row;
            })
            ->all();
    }

    protected function replaceRelatedRows($table, $productId, array $rows)
    {
        DB::table($table)->where('product_id', $productId)->delete();

        if ($rows) {
            DB::table($table)->insert($rows);
        }
    }

    protected function backupImages($importId, $productId, array $snapshot): array
    {
        $disk = Storage::disk('public');
        $backups = [];

        foreach ($this->collectPaths($snapshot) as $path) {
            if (!$path || !$disk->exists($path)) {
                continue;
            }

            $backup = 'product-import-backups/' . $importId . '/' . $productId . '/' . ltrim($path, '/');

            // Never overwrite the earliest backup of the same import.
            if (!$disk->exists($backup)) {
                $disk->put($backup, $disk->get($path));
            }

            $backups[$path] = $backup;
        }

        return $backups;
    }

    protected function restoreBackupFiles(array $backups)
    {
        $disk = Storage::disk('public');

        foreach ($backups as $original => $backup) {
            if ($disk->exists($backup)) {
                $disk->put($original, $disk->get($backup));
            }
        }
    }

    protected function deleteFilesMissingFromBefore(array $before, array $after)
    {
        $beforePaths = $this->collectPaths($before);
        $afterPaths = $this->collectPaths($after);
        $disk = Storage::disk('public');

        foreach ($afterPaths as $path) {
            if ($path && !in_array($path, $beforePaths, true) && $disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    protected function collectPaths(array $snapshot): array
    {
        $paths = [];

        if (!empty($snapshot['product']['image'])) {
            $paths[] = (string) $snapshot['product']['image'];
        }

        foreach ((array) ($snapshot['images'] ?? []) as $image) {
            if (!empty($image['path'])) {
                $paths[] = (string) $image['path'];
            }
        }

        return array_values(array_unique($paths));
    }
}
