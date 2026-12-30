<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;

class ProductExternalUploadService
{
    public const ACTION_CREATE = Product::EXTERNAL_UPLOAD_ACTION_CREATE;
    public const ACTION_UPDATE = Product::EXTERNAL_UPLOAD_ACTION_UPDATE;

    /**
     * Flag a product as needing a manual upload to the external system.
     *
     * A vendor-created product stays a "create" until an admin marks it as
     * uploaded, even if the vendor edits it multiple times. Later edits after
     * completion are tracked as "update" and merge their changed fields.
     *
     * @param  array<int, string>  $changes
     */
    public function markPending(Product $product, string $action, array $changes = [], ?User $actor = null): Product
    {
        $isAlreadyPending = $product->isPendingExternalUpload();
        $existingAction = $isAlreadyPending ? $product->external_upload_action : null;
        $existingChanges = $isAlreadyPending ? (array) ($product->external_upload_changes ?? []) : [];

        $resolvedAction = ($existingAction === self::ACTION_CREATE || $action === self::ACTION_CREATE)
            ? self::ACTION_CREATE
            : self::ACTION_UPDATE;

        if ($resolvedAction === self::ACTION_CREATE) {
            // The whole product will be uploaded, so a partial change list is noise.
            $mergedChanges = [];
        } else {
            $mergedChanges = array_values(array_unique(array_filter(array_merge($existingChanges, $changes))));
        }

        $product->forceFill([
            'external_upload_status'       => Product::EXTERNAL_UPLOAD_PENDING,
            'external_upload_action'       => $resolvedAction,
            'external_upload_changes'      => $mergedChanges ?: null,
            'external_upload_requested_at' => now(),
            'external_upload_completed_at' => null,
            'external_upload_completed_by' => null,
        ])->save();

        return $product;
    }

    /**
     * Decide the pending action for a vendor edit/import of an existing product.
     */
    public function resolveVendorAction(Product $product): string
    {
        if ($product->isPendingExternalUpload()) {
            return $product->external_upload_action ?: self::ACTION_UPDATE;
        }

        // Editing an existing product is always an update; a genuinely new
        // vendor product is flagged as a create when it is first saved.
        return self::ACTION_UPDATE;
    }

    /**
     * Clear the pending upload flag, recording who completed it and when.
     */
    public function markCompleted(Product $product, ?User $actor = null): Product
    {
        $product->forceFill([
            'external_upload_status'       => null,
            'external_upload_action'       => null,
            'external_upload_changes'      => null,
            'external_upload_completed_at' => now(),
            'external_upload_completed_by' => $actor ? $actor->id : null,
        ])->save();

        return $product;
    }

    /**
     * Clear the pending upload flag for multiple products at once.
     *
     * @param  array<int, int>  $ids
     */
    public function markCompletedMany(array $ids, User $actor): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if (!$ids) {
            return 0;
        }

        return Product::whereIn('id', $ids)
            ->where('external_upload_status', Product::EXTERNAL_UPLOAD_PENDING)
            ->update([
                'external_upload_status'       => null,
                'external_upload_action'       => null,
                'external_upload_changes'      => null,
                'external_upload_completed_at' => now(),
                'external_upload_completed_by' => $actor->id,
                'updated_at'                   => now(),
            ]);
    }

    /**
     * Build the rows for the manual-upload export using the external system's
     * template_lyvo columns.
     *
     * @return array<int, array<int, mixed>>
     */
    public function exportRows($products): array
    {
        $rows = [ProductImportService::TEMPLATE_HEADERS];

        foreach ($products as $product) {
            $values = $this->exportValues($product);
            $row = [];

            foreach (ProductImportService::TEMPLATE_HEADERS as $header) {
                $row[] = $values[$header] ?? '';
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Map one product to the external sheet columns.
     *
     * @return array<string, mixed>
     */
    public function exportValues(Product $product): array
    {
        $product->loadMissing(['vendor', 'translations', 'collections', 'images', 'primaryImage']);

        $translation = $product->translationFor('ar');
        $collection = $product->collections->first();
        $vendor = $product->vendor;

        $vendorProviderId = '';
        if ($vendor) {
            $vendorProviderId = (string) ($vendor->external_id ?: ($vendor->code ?: ''));
        }

        $collectionExternalId = '';
        if ($collection) {
            $collectionExternalId = (string) ($collection->external_id ?: $product->external_collection_id ?: '');
        } elseif (!empty($product->external_collection_id)) {
            $collectionExternalId = (string) $product->external_collection_id;
        }

        $values = [
            'productid'          => (string) ($product->external_id ?? ''),
            'sku'                => (string) ($product->external_sku ?: ($product->sku ?? '')),
            // SKU of the product as known by the vendor/client. The external
            // system keeps its own SKU in `sku`; vendor_sku must stay the
            // dashboard/vendor SKU for vendor-created and synced products alike.
            'vendor_sku'         => (string) ($product->vendor_sku ?: ($product->sku ?? '')),
            'name_en'            => (string) ($product->title ?? ''),
            'name_ar'            => (string) ($translation->title ?? ''),
            'description_en'     => (string) ($product->description ?? ''),
            'description_ar'     => (string) ($translation->description ?? ''),
            'productavail'       => $product->isActive() ? 'Active' : 'Draft',
            'quantity'           => (int) $product->quantity,
            'price'              => (float) $product->price,
            'has_sale'           => 0,
            'productindex'       => (int) $product->sort_index,
            'vendorname'         => (string) ($vendor->name ?? ''),
            'vendorphone'        => (string) ($vendor->phone ?? ''),
            'vendorproviderid'   => $vendorProviderId,
            'refcollectionid'    => $collectionExternalId,
            'collectionname'     => (string) ($collection->name ?? ''),
            'MainImageLink'      => (string) ($product->getImageUrl() ?: ''),
            'productsitelink'    => '',
        ];

        // Fill the remaining template columns with empty values.
        $all = [];
        foreach (ProductImportService::TEMPLATE_HEADERS as $header) {
            $all[$header] = $values[$header] ?? '';
        }

        return $all;
    }
}
