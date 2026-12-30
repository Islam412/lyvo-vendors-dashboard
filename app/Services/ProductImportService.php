<?php

namespace App\Services;

use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\ProductVideo;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProductImportService
{
    /**
     * Maximum number of rows accepted in a single import.
     */
    public const MAX_ROWS = 5000;

    /**
     * Column headers matching the template_lyvo sheet format.
     */
    public const TEMPLATE_HEADERS = [
        'productid', 'sku', 'vendor_sku', 'name_en', 'name_ar', 'name_chin',
        'description_en', 'description_ar', 'description_chin',
        'short_description_en', 'short_description_ar',
        'productavail', 'quantity', 'price', 'sale_price', 'has_sale',
        'measurement_unit', 'minimumproductquant', 'maximumproductquant',
        'maximumproductquantityperday', 'orderedquantity', 'productcashbackvalue',
        'productindex', 'deliverydatetext', 'quantavailtype', 'productshippingfees',
        'cost_price', 'vendorname', 'vendorphone', 'vendorproviderid',
        'productcanrate', 'isrequiredsubscription', 'is_unify_variants_quantity',
        'prodaffpercentprofit', 'lastquantityadded', 'tags',
        'refcollectionid', 'collectionname', 'MainImageLink', 'productsitelink',
    ];

    /**
     * Sample row values matching TEMPLATE_HEADERS order.
     */
    public const TEMPLATE_SAMPLE = [
        '1001', 'SKU-1001', 'SKU-1001', 'Sample product', 'منتج تجريبي', '',
        'Product description', 'وصف المنتج', '',
        'Short description', 'وصف مختصر',
        'Active', '10', '99.99', '0.00', '0',
        '', '0', '30',
        '10000', '0', '0',
        '0', '', 'limit', '',
        '', '', '', '',
        '', '', '',
        '', '', '',
        '12', 'Home Decor', '', 'https://example.com/product/1001',
    ];

    /**
     * Column aliases accepted for the external products sheet.
     */
    private const EXTERNAL_ALIASES = [
        'external_id'        => ['productid', 'product_id', 'external_id'],
        'external_sku'       => ['sku', 'external_sku', 'productsku'],
        'vendor_sku'         => ['vendor_sku', 'vendor sku', 'vendor-sku', 'vendorsku'],
        'title'              => ['name_en', 'title', 'name', 'productname'],
        'title_ar'           => ['name_ar', 'title_ar'],
        'description'        => ['description_en', 'description'],
        'description_ar'     => ['description_ar'],
        'price'              => ['price'],
        'quantity'           => ['quantity', 'qty'],
        'status'             => ['productavail', 'status', 'availability'],
        'vendor_external_id' => ['vendorproviderid', 'vendor_provider_id', 'vendorid', 'vendor_id'],
        'image_url'          => ['mainimagelink', 'image_url', 'image'],
        'collection_external_id' => ['refcollectionid', 'ref_collection_id', 'collection_ref_id', 'collection_id'],
        'collection_name'    => ['collectionname', 'collection_name', 'collection'],
    ];

    /**
     * Required sheet columns mapped to their internal normalized field.
     */
    private const EXTERNAL_REQUIRED_COLUMNS = [
        'productid'        => 'external_id',
        'sku'              => 'external_sku',
        'name_en'          => 'title',
        'price'            => 'price',
        'quantity'         => 'quantity',
        'productavail'     => 'status',
        'vendorproviderid' => 'vendor_external_id',
    ];

    protected $ActivityLogsService;

    protected $history;

    protected $externalUpload;

    protected $imageImports;

    public function __construct(
        ActivityLogsService $ActivityLogsService,
        ?ProductImportHistoryService $history = null,
        ?ProductExternalUploadService $externalUpload = null,
        ?ProductImageImportService $imageImports = null
    ) {
        $this->ActivityLogsService = $ActivityLogsService;
        $this->history = $history ?: app(ProductImportHistoryService::class);
        $this->externalUpload = $externalUpload ?: app(ProductExternalUploadService::class);
        $this->imageImports = $imageImports ?: app(ProductImageImportService::class);
    }

    /**
     * Import products for the given vendor.
     *
     * Existing products (same vendor + same SKU) are updated, others are created.
     * Legacy products without a SKU are matched by title and receive the SKU from the file.
     *
     * @param  array  $rows
     * @param  int    $vendorId
     * @param  User   $user
     * @return array
     */
    public function import(array $rows, $vendorId, User $user)
    {
        $summary = [
            'total'    => count($rows),
            'created'  => 0,
            'updated'  => 0,
            'failed'   => 0,
            'errors'   => [],
            'warnings' => [],
        ];

        $canUpdate = $user->has_permission('update-products');

        $import = ProductImport::create([
            'vendor_id'  => $vendorId,
            'mode'       => ProductImport::MODE_STANDARD,
            'user_id'    => $user->id,
            'token'      => Str::random(48),
            'status'     => ProductImport::STATUS_RUNNING,
            'can_update' => $canUpdate,
            'total_rows' => count($rows),
            'started_at' => now(),
        ]);

        // Preload vendor products so we can match rows by external id first,
        // then SKU (or legacy title when SKU is still empty).
        $existingByExternalId = Product::where('vendor_id', $vendorId)
            ->whereNotNull('external_id')
            ->where('external_id', '!=', '')
            ->get()
            ->keyBy(function (Product $product) {
                return trim((string) $product->external_id);
            })
            ->all();

        $existingBySku = Product::where('vendor_id', $vendorId)
            ->whereNotNull('sku')
            ->get()
            ->keyBy(function (Product $product) {
                return mb_strtolower($product->sku, 'UTF-8');
            })
            ->all();

        $existingByTitle = Product::where('vendor_id', $vendorId)
            ->whereNull('sku')
            ->get()
            ->keyBy(function (Product $product) {
                return mb_strtolower($product->title, 'UTF-8');
            })
            ->all();

        foreach (array_values($rows) as $index => $row) {
            $rowNumber = $index + 2; // first data row is Excel/CSV row 2 (row 1 is the header)

            if (!is_array($row)) {
                $summary['failed']++;
                $summary['errors'][] = [
                    'row'     => $rowNumber,
                    'title'   => '',
                    'message' => trans('admin.Invalid row data'),
                ];

                continue;
            }

            $data = $this->normalizeRow($row);

            $validator = Validator::make($data, [
                'sku'         => 'required|string|max:100',
                'external_sku' => 'nullable|string|max:100',
                'vendor_sku'  => 'nullable|string|max:100',
                'title'       => 'required|string|max:1000',
                'title_ar'    => 'nullable|string|max:1000',
                'description' => 'nullable|string',
                'description_ar' => 'nullable|string',
                'price'       => 'required|numeric|min:0',
                'quantity'    => 'required|integer|min:0',
                'status'      => 'nullable|in:0,1',
                'collection_name'   => 'nullable|string|max:255',
                'collection_ref_id' => 'nullable|string|max:100',
                'source_id'         => 'nullable|string|max:100',
                'video_url'         => 'nullable|string|max:2048',
                'image_url'   => 'nullable|string|max:2048',
                'image_urls'  => 'nullable|array',
                'image_urls.*' => 'nullable|string|max:2048',
            ]);

            if ($validator->fails()) {
                $summary['failed']++;
                $summary['errors'][] = [
                    'row'     => $rowNumber,
                    'title'   => $data['title'],
                    'message' => $validator->errors()->first(),
                ];

                continue;
            }

            $clean = $validator->validated();

            $skuKey = mb_strtolower($clean['sku'], 'UTF-8');
            $titleKey = mb_strtolower($clean['title'], 'UTF-8');
            $sourceId = trim((string) ($clean['source_id'] ?? ''));

            $product = ($sourceId !== '' ? ($existingByExternalId[$sourceId] ?? null) : null)
                ?? $existingBySku[$skuKey]
                ?? $existingByTitle[$titleKey]
                ?? null;

            if ($product && !$canUpdate) {
                $summary['failed']++;
                $summary['errors'][] = [
                    'row'     => $rowNumber,
                    'title'   => $clean['title'],
                    'message' => trans('admin.You do not have permission to update products'),
                ];

                continue;
            }

            $isNew = $product === null;
            $beforeSnapshot = $isNew ? null : $this->history->snapshotForChange($import->id, $product);

            $changedFields = [];

            try {
                $product = $this->saveProduct($product, $clean, $vendorId, $user->id, $changedFields);
                $status = $isNew ? 'create' : 'update';
            } catch (\Throwable $e) {
                $summary['failed']++;
                $summary['errors'][] = [
                    'row'     => $rowNumber,
                    'title'   => $clean['title'],
                    'message' => $e->getMessage(),
                ];

                continue;
            }

            if ($status === 'create') {
                $summary['created']++;
            } else {
                $summary['updated']++;
            }

            if (!empty($product->external_id)) {
                $existingByExternalId[trim((string) $product->external_id)] = $product;
            }
            $existingBySku[$skuKey] = $product;
            if (!empty($product->sku)) {
                $existingBySku[mb_strtolower((string) $product->sku, 'UTF-8')] = $product;
            }
            unset($existingByTitle[$titleKey]);

            $this->attachCollection($product, $clean, $rowNumber, $summary);

            if (!empty($clean['video_url'])) {
                $this->attachVideo($product, $clean, $rowNumber, $summary);
            }

            $this->queueImages($product, $clean, (int) $import->id);

            $this->trackChange($import->id, $beforeSnapshot, $product, $rowNumber, $isNew);

            $this->log($product->id, $status, $user->id);

            if ($user->isVendor()) {
                $uploadChanges = $this->externalUploadChanges($changedFields, $clean);

                if ($isNew) {
                    $this->externalUpload->markPending($product, ProductExternalUploadService::ACTION_CREATE, [], $user);
                } elseif (!empty($uploadChanges)) {
                    $this->externalUpload->markPending(
                        $product,
                        $this->externalUpload->resolveVendorAction($product),
                        $uploadChanges,
                        $user
                    );
                }
            }
        }

        $import->processed_rows = $summary['created'] + $summary['updated'] + $summary['failed'];
        $import->created_count = $summary['created'];
        $import->updated_count = $summary['updated'];
        $import->failed_count = $summary['failed'];
        $import->warning_count = count($summary['warnings']);
        $import->status = ProductImport::STATUS_COMPLETED;
        $import->finished_at = now();
        $import->save();

        return $summary;
    }

    /**
     * Import a single row and return its outcome.
     *
     * Used by the queued (chunked) import where every row is tracked in
     * product_import_items and processed independently of the others.
     *
     * @param  array  $row
     * @param  int    $rowNumber
     * @param  int    $vendorId
     * @param  User   $user
     * @param  bool   $canUpdate
     * @return array{status:string,title:string,product_id:?int,message:?string,warnings:array}
     */
    public function importRow(array $row, $rowNumber, $vendorId, User $user, $canUpdate = false, $importId = null)
    {
        $result = [
            'status'     => 'failed',
            'title'      => '',
            'product_id' => null,
            'message'    => null,
            'warnings'   => [],
        ];

        $data = $this->normalizeRow($row);
        $result['title'] = (string) ($data['title'] ?? '');

        $validator = Validator::make($data, [
            'sku'         => 'required|string|max:100',
            'external_sku' => 'nullable|string|max:100',
            'vendor_sku'  => 'nullable|string|max:100',
            'title'       => 'required|string|max:1000',
            'title_ar'    => 'nullable|string|max:1000',
            'description' => 'nullable|string',
            'description_ar' => 'nullable|string',
            'price'       => 'required|numeric|min:0',
            'quantity'    => 'required|integer|min:0',
            'status'      => 'nullable|in:0,1',
            'collection_name'   => 'nullable|string|max:255',
            'collection_ref_id' => 'nullable|string|max:100',
            'source_id'         => 'nullable|string|max:100',
            'video_url'         => 'nullable|string|max:2048',
            'image_url'   => 'nullable|string|max:2048',
            'image_urls'  => 'nullable|array',
            'image_urls.*' => 'nullable|string|max:2048',
        ]);

        if ($validator->fails()) {
            $result['message'] = $validator->errors()->first();

            return $result;
        }

        $clean = $validator->validated();
        $skuKey = mb_strtolower($clean['sku'], 'UTF-8');
        $titleKey = mb_strtolower($clean['title'], 'UTF-8');
        $sourceId = trim((string) ($clean['source_id'] ?? ''));

        $product = null;

        if ($sourceId !== '') {
            $product = Product::where('external_id', $sourceId)
                ->where('vendor_id', $vendorId)
                ->first();
        }

        if (!$product) {
            $product = Product::where('vendor_id', $vendorId)
                ->whereNotNull('sku')
                ->whereRaw('LOWER(sku) = ?', [$skuKey])
                ->first();
        }

        if (!$product) {
            $product = Product::where('vendor_id', $vendorId)
                ->whereNull('sku')
                ->whereRaw('LOWER(title) = ?', [$titleKey])
                ->first();
        }

        if ($product && !$canUpdate) {
            $result['message'] = trans('admin.You do not have permission to update products');

            return $result;
        }

        $isNew = $product === null;
        $beforeSnapshot = ($importId && !$isNew) ? $this->history->snapshotForChange((int) $importId, $product) : null;

        $changedFields = [];

        try {
            $product = $this->saveProduct($product, $clean, $vendorId, $user->id, $changedFields);
        } catch (\Throwable $e) {
            $result['message'] = $e->getMessage();

            return $result;
        }

        $status = $isNew ? 'create' : 'update';
        $summary = ['warnings' => []];

        $this->attachCollection($product, $clean, $rowNumber, $summary);

        if (!empty($clean['video_url'])) {
            $this->attachVideo($product, $clean, $rowNumber, $summary);
        }

        $this->queueImages($product, $clean, $importId ? (int) $importId : null);

        $this->trackChange($importId, $beforeSnapshot, $product, $rowNumber, $isNew);

        $this->log($product->id, $status, $user->id);

        if ($user->isVendor()) {
            $uploadChanges = $this->externalUploadChanges($changedFields, $clean);

            if ($isNew) {
                $this->externalUpload->markPending($product, ProductExternalUploadService::ACTION_CREATE, [], $user);
            } elseif (!empty($uploadChanges)) {
                $this->externalUpload->markPending(
                    $product,
                    $this->externalUpload->resolveVendorAction($product),
                    $uploadChanges,
                    $user
                );
            }
        }

        $result['status'] = $isNew ? 'created' : 'updated';
        $result['product_id'] = $product->id;
        $result['warnings'] = $summary['warnings'];

        return $result;
    }

    /**
     * Strict preflight validation for the external products sheet.
     *
     * Blocking errors abort the whole sync before the queue starts:
     * missing columns, missing/invalid required values, duplicate productid or
     * sku inside the same file, unknown vendor ids and identifier conflicts
     * with products already linked in Lyvo.
     *
     * Optional data (images, Arabic title/description, price = 0) is allowed.
     *
     * @return array<string, array<int, string>> errors keyed by "file" / "rows.{index}"
     */
    public function validateExternalRows(array $rows)
    {
        $errors = [];
        $rows = array_values($rows);

        if (!$rows) {
            $errors['file'][] = trans('admin.The file contains no rows');

            return $errors;
        }

        // Detect missing required sheet columns from the header keys present in the rows.
        $availableKeys = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            foreach ($row as $key => $value) {
                $cleanKey = preg_replace('/^\xEF\xBB\xBF/', '', (string) $key);
                $availableKeys[trim(mb_strtolower($cleanKey, 'UTF-8'))] = true;
            }
        }

        $missingColumns = [];

        foreach (self::EXTERNAL_REQUIRED_COLUMNS as $columnLabel => $field) {
            $found = false;

            foreach (self::EXTERNAL_ALIASES[$field] as $alias) {
                if (isset($availableKeys[$alias])) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                $missingColumns[] = $columnLabel;
            }
        }

        if ($missingColumns) {
            foreach ($missingColumns as $column) {
                $errors['file'][] = trans('admin.Missing required column: :column', ['column' => $column]);
            }

            return $errors;
        }

        $normalizedRows = [];
        $seenExternalIds = [];
        $seenSkus = [];
        $vendorIds = [];

        $addRowError = function ($index, $rowNumber, $message) use (&$errors) {
            $errors['rows.' . $index][] = trans('admin.Row :row', ['row' => $rowNumber]) . ': ' . $message;
        };

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;

            if (!is_array($row)) {
                $addRowError($index, $rowNumber, trans('admin.Invalid row data'));
                $normalizedRows[$index] = null;
                continue;
            }

            $data = $this->normalizeExternalRow($row);
            $normalizedRows[$index] = $data;

            // external_id (productid)
            $externalId = $data['external_id'] !== null ? trim((string) $data['external_id']) : '';

            if ($externalId === '') {
                $addRowError($index, $rowNumber, trans('admin.:field is required.', ['field' => 'productid']));
            } elseif (mb_strlen($externalId, 'UTF-8') > 100) {
                $addRowError($index, $rowNumber, trans('admin.The :field may not be greater than :max characters.', ['field' => 'productid', 'max' => 100]));
            }

            // external_sku (sku)
            $externalSku = trim((string) $data['external_sku']);

            if ($externalSku === '') {
                $addRowError($index, $rowNumber, trans('admin.:field is required.', ['field' => 'sku']));
            } elseif (mb_strlen($externalSku, 'UTF-8') > 100) {
                $addRowError($index, $rowNumber, trans('admin.The :field may not be greater than :max characters.', ['field' => 'sku', 'max' => 100]));
            }

            // title (name_en)
            $title = trim((string) $data['title']);

            if ($title === '') {
                $addRowError($index, $rowNumber, trans('admin.:field is required.', ['field' => 'name_en']));
            } elseif (mb_strlen($title, 'UTF-8') > 255) {
                $addRowError($index, $rowNumber, trans('admin.The :field may not be greater than :max characters.', ['field' => 'name_en', 'max' => 255]));
            }

            // price
            $rawPrice = $data['raw_price'] ?? null;
            $price = $data['price'];

            if ($rawPrice === null || trim((string) $rawPrice) === '') {
                $addRowError($index, $rowNumber, trans('admin.:field is required.', ['field' => 'price']));
            } elseif (!is_numeric((string) $price) || !is_finite((float) $price) || (float) $price < 0) {
                $addRowError($index, $rowNumber, trans('admin.:field must be a number greater than or equal to 0.', ['field' => 'price']));
            }

            // quantity
            $rawQuantity = $data['raw_quantity'] ?? null;
            $quantity = $data['quantity'];

            if ($rawQuantity === null || trim((string) $rawQuantity) === '') {
                $addRowError($index, $rowNumber, trans('admin.:field is required.', ['field' => 'quantity']));
            } elseif (!is_int($quantity) || $quantity < 0) {
                $addRowError($index, $rowNumber, trans('admin.:field must be a whole number greater than or equal to 0.', ['field' => 'quantity']));
            }

            // status (productavail)
            $rawStatus = $data['raw_status'] ?? null;

            if ($rawStatus === null || trim((string) $rawStatus) === '') {
                $addRowError($index, $rowNumber, trans('admin.:field is required.', ['field' => 'productavail']));
            } elseif ($data['status'] === null) {
                $addRowError($index, $rowNumber, trans('admin.Invalid value for :field: allowed values are Active and Draft.', ['field' => 'productavail']));
            }

            // vendor provider id (vendorproviderid)
            $vendorId = $data['vendor_external_id'] !== null ? trim((string) $data['vendor_external_id']) : '';

            if ($vendorId === '') {
                $addRowError($index, $rowNumber, trans('admin.:field is required.', ['field' => 'vendorproviderid']));
            } elseif (mb_strlen($vendorId, 'UTF-8') > 100) {
                $addRowError($index, $rowNumber, trans('admin.The :field may not be greater than :max characters.', ['field' => 'vendorproviderid', 'max' => 100]));
            } else {
                $vendorIds[$vendorId] = true;
            }

            // Optional vendor SKU (the SKU known by the vendor/client).
            $vendorSku = $data['vendor_sku'] !== null ? trim((string) $data['vendor_sku']) : '';

            if ($vendorSku !== '' && mb_strlen($vendorSku, 'UTF-8') > 100) {
                $addRowError($index, $rowNumber, trans('admin.The :field may not be greater than :max characters.', ['field' => 'vendor_sku', 'max' => 100]));
            }

            // Optional leaf collection reference (refcollectionid).
            $collectionId = $data['collection_external_id'] ?? null;

            if ($collectionId !== null && mb_strlen((string) $collectionId, 'UTF-8') > 100) {
                $addRowError($index, $rowNumber, trans('admin.The :field may not be greater than :max characters.', ['field' => 'refcollectionid', 'max' => 100]));
            }

            // Duplicates inside the same file.
            if ($externalId !== '') {
                $key = mb_strtolower($externalId, 'UTF-8');

                if (isset($seenExternalIds[$key])) {
                    $addRowError($index, $rowNumber, trans('admin.Duplicate :field :value (first seen on row :first).', [
                        'field' => 'productid',
                        'value' => $externalId,
                        'first' => $seenExternalIds[$key],
                    ]));
                } else {
                    $seenExternalIds[$key] = $rowNumber;
                }
            }

            if ($externalSku !== '') {
                $key = mb_strtolower($externalSku, 'UTF-8');

                if (isset($seenSkus[$key])) {
                    $addRowError($index, $rowNumber, trans('admin.Duplicate :field :value (first seen on row :first).', [
                        'field' => 'sku',
                        'value' => $externalSku,
                        'first' => $seenSkus[$key],
                    ]));
                } else {
                    $seenSkus[$key] = $rowNumber;
                }
            }
        }

        // Vendors must be synced first.
        if ($vendorIds) {
            $existingVendors = [];

            foreach (array_chunk(array_keys($vendorIds), 500) as $chunk) {
                foreach (Vendor::whereIn('external_id', $chunk)->pluck('external_id')->all() as $id) {
                    $existingVendors[(string) $id] = true;
                }
            }

            foreach ($normalizedRows as $index => $data) {
                if (!$data) {
                    continue;
                }

                $vendorId = $data['vendor_external_id'] !== null ? trim((string) $data['vendor_external_id']) : '';

                if ($vendorId !== '' && !isset($existingVendors[$vendorId])) {
                    $addRowError($index, $index + 2, trans('admin.Vendor not found for vendorproviderid :id', ['id' => $vendorId]));
                }
            }
        }

        // Preload existing products for identifier conflict checks.
        $externalIdKeys = [];
        $skuKeys = [];

        foreach ($normalizedRows as $data) {
            if (!$data) {
                continue;
            }

            if (!empty($data['external_id'])) {
                $externalIdKeys[mb_strtolower((string) $data['external_id'], 'UTF-8')] = (string) $data['external_id'];
            }

            if (!empty($data['external_sku'])) {
                $skuKeys[mb_strtolower((string) $data['external_sku'], 'UTF-8')] = (string) $data['external_sku'];
            }
        }

        $productsById = [];
        $productsBySku = [];
        $matchedProducts = [];

        foreach (array_chunk(array_values($externalIdKeys), 500) as $chunk) {
            foreach (Product::whereIn('external_id', $chunk)->get() as $product) {
                $productsById[mb_strtolower((string) $product->external_id, 'UTF-8')] = $product;
                $matchedProducts[$product->id] = $product;
            }
        }

        foreach (array_chunk(array_keys($skuKeys), 500) as $chunk) {
            $found = Product::where(function ($query) use ($chunk) {
                $query->whereIn(DB::raw('LOWER(external_sku)'), $chunk)
                    ->orWhereIn(DB::raw('LOWER(sku)'), $chunk);
            })->get();

            foreach ($found as $product) {
                $matchedProducts[$product->id] = $product;
            }
        }

        foreach ($matchedProducts as $product) {
            foreach (['external_sku', 'sku'] as $field) {
                $key = mb_strtolower(trim((string) $product->{$field}), 'UTF-8');

                if ($key !== '') {
                    $productsBySku[$key][$product->id] = $product;
                }
            }
        }

        foreach ($normalizedRows as $index => $data) {
            if (!$data) {
                continue;
            }

            $externalId = trim((string) ($data['external_id'] ?? ''));
            $externalSku = trim((string) ($data['external_sku'] ?? ''));

            if ($externalId === '' || $externalSku === '') {
                continue;
            }

            $extKey = mb_strtolower($externalId, 'UTF-8');
            $skuKey = mb_strtolower($externalSku, 'UTF-8');
            $byExternal = $productsById[$extKey] ?? null;
            $matches = $productsBySku[$skuKey] ?? [];

            if ($byExternal) {
                foreach ($matches as $match) {
                    if ((int) $match->id !== (int) $byExternal->id) {
                        $addRowError($index, $index + 2, trans('admin.Product conflict: SKU is linked to another product.'));
                        break;
                    }
                }
            } elseif (count($matches) > 1) {
                $addRowError($index, $index + 2, trans('admin.Product conflict: SKU matches more than one product.'));
            } elseif (count($matches) === 1) {
                $match = reset($matches);

                if (!empty($match->external_id) && mb_strtolower((string) $match->external_id, 'UTF-8') !== $extKey) {
                    $addRowError($index, $index + 2, trans('admin.Product conflict: SKU belongs to a product linked to another external ID.'));
                }
            }
        }

        return $errors;
    }

    /**
     * Import a single row from the external system products sheet.
     *
     * The external system is the source of truth for products: rows are
     * matched by external product id first, then by external SKU / SKU,
     * and any conflict between identifiers fails the row instead of guessing.
     *
     * @param  array  $row
     * @param  int    $rowNumber
     * @param  User   $user
     * @param  bool   $canUpdate
     * @return array{status:string,title:string,product_id:?int,message:?string,warnings:array}
     */
    public function importExternalRow(array $row, $rowNumber, User $user, $canUpdate = false, $importId = null)
    {
        $result = [
            'status'     => 'failed',
            'title'      => '',
            'product_id' => null,
            'message'    => null,
            'warnings'   => [],
        ];

        $data = $this->normalizeExternalRow($row);
        $result['title'] = (string) ($data['title'] ?? '');

        $validator = Validator::make($data, [
            'external_id'        => 'required|string|max:100',
            'external_sku'       => 'required|string|max:100',
            'vendor_sku'         => 'nullable|string|max:100',
            'title'              => 'required|string|max:1000',
            'title_ar'           => 'nullable|string|max:1000',
            'description'        => 'nullable|string',
            'description_ar'     => 'nullable|string',
            'price'              => 'required|numeric|min:0',
            'quantity'           => 'required|integer|min:0',
            'status'             => 'nullable|in:0,1',
            'vendor_external_id' => 'required|string|max:100',
            'image_url'          => 'nullable|string|max:2048',
            'image_urls'         => 'nullable|array',
            'image_urls.*'       => 'nullable|string|max:2048',
            'collection_external_id' => 'nullable|string|max:100',
            'collection_name'    => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            $result['message'] = $validator->errors()->first();

            return $result;
        }

        $clean = $validator->validated();

        // Resolve the vendor from the external vendor id (vendors sheet owns it).
        $vendor = Vendor::where('external_id', $clean['vendor_external_id'])->first();

        if (!$vendor) {
            $result['message'] = trans('admin.Vendor not found for vendorproviderid :id', [
                'id' => $clean['vendor_external_id'],
            ]);

            return $result;
        }

        $skuKey = mb_strtolower($clean['external_sku'], 'UTF-8');

        $byExternal = Product::where('external_id', $clean['external_id'])->first();

        if ($byExternal) {
            // Another product must not own the same external SKU / SKU.
            $conflict = Product::where('id', '!=', $byExternal->id)
                ->where(function ($query) use ($skuKey) {
                    $query->whereRaw('LOWER(external_sku) = ?', [$skuKey])
                        ->orWhereRaw('LOWER(sku) = ?', [$skuKey]);
                })
                ->exists();

            if ($conflict) {
                $result['message'] = trans('admin.Product conflict: SKU is linked to another product.');
                $result['product_id'] = $byExternal->id;

                return $result;
            }

            $product = $byExternal;
        } else {
            $matches = Product::where(function ($query) use ($skuKey) {
                $query->whereRaw('LOWER(external_sku) = ?', [$skuKey])
                    ->orWhereRaw('LOWER(sku) = ?', [$skuKey]);
            })->get();

            if ($matches->count() > 1) {
                $result['message'] = trans('admin.Product conflict: SKU matches more than one product.');

                return $result;
            }

            $product = $matches->first();

            if ($product && !empty($product->external_id) && (string) $product->external_id !== (string) $clean['external_id']) {
                $result['message'] = trans('admin.Product conflict: SKU belongs to a product linked to another external ID.');

                return $result;
            }
        }

        if ($product && !$canUpdate) {
            $result['message'] = trans('admin.You do not have permission to update products');

            return $result;
        }

        $isNew = $product === null;
        $beforeSnapshot = ($importId && !$isNew) ? $this->history->snapshotForChange((int) $importId, $product) : null;

        try {
            $product = $this->saveExternalProduct($product, $clean, $vendor->id, $user->id);
        } catch (\Throwable $e) {
            $result['message'] = $e->getMessage();

            return $result;
        }

        $summary = ['warnings' => []];

        $collectionClean = [
            'title'             => $clean['title'],
            'collection_ref_id' => $clean['collection_external_id'] ?? null,
            'collection_name'   => $clean['collection_name'] ?? null,
        ];
        $this->attachCollection($product, $collectionClean, $rowNumber, $summary);

        $this->queueImages($product, $clean, $importId ? (int) $importId : null);

        // The row came from the external system, so any pending vendor upload is resolved.
        if ($product->isPendingExternalUpload()) {
            $this->externalUpload->markCompleted($product, $user);
        }

        $this->trackChange($importId, $beforeSnapshot, $product, $rowNumber, $isNew);

        $this->log($product->id, $isNew ? 'create' : 'update', $user->id);

        $result['status'] = $isNew ? 'created' : 'updated';
        $result['product_id'] = $product->id;
        $result['warnings'] = $summary['warnings'];

        return $result;
    }

    /**
     * Normalize a row from the external products export.
     */
    private function normalizeExternalRow(array $row)
    {
        $normalizedKeys = [];

        foreach ($row as $key => $value) {
            $cleanKey = preg_replace('/^\xEF\xBB\xBF/', '', (string) $key);
            $normalizedKeys[trim(mb_strtolower($cleanKey, 'UTF-8'))] = $value;
        }

        $row = $normalizedKeys;

        $aliases = self::EXTERNAL_ALIASES;

        $normalized = [
            'external_id'        => null,
            'external_sku'       => '',
            'vendor_sku'         => null,
            'title'              => '',
            'title_ar'           => null,
            'description'        => null,
            'description_ar'     => null,
            'price'              => null,
            'quantity'           => 0,
            'status'             => null,
            'vendor_external_id' => null,
            'image_url'          => null,
            'image_urls'         => [],
            'collection_external_id' => null,
            'collection_name'    => null,
        ];

        foreach ($aliases as $field => $keys) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $row)) {
                    $normalized[$field] = $row[$key];
                    break;
                }
            }
        }

        $normalized['image_urls'] = $this->extractImageUrls($row);
        if (!$normalized['image_urls']) {
            $fallbackImage = $this->nullIfBlank($normalized['image_url'] ?? null);
            if ($fallbackImage !== null) {
                $normalized['image_urls'] = [$fallbackImage];
            }
        }
        $normalized['image_url'] = $normalized['image_urls'][0] ?? null;

        $normalized['external_id'] = $this->nullIfBlank($normalized['external_id']);
        $normalized['external_sku'] = mb_strtoupper(trim((string) $normalized['external_sku']), 'UTF-8');
        $normalized['vendor_sku'] = $this->nullIfBlank($normalized['vendor_sku']);
        if ($normalized['vendor_sku'] !== null) {
            $normalized['vendor_sku'] = mb_strtoupper(trim((string) $normalized['vendor_sku']), 'UTF-8');
        }
        $normalized['title'] = trim((string) $normalized['title']);
        $normalized['title_ar'] = $this->nullIfBlank($normalized['title_ar']);
        $normalized['description'] = $this->nullIfBlank($normalized['description']);
        $normalized['description_ar'] = $this->nullIfBlank($normalized['description_ar']);
        $normalized['image_url'] = $this->nullIfBlank($normalized['image_url']);
        $normalized['vendor_external_id'] = $this->nullIfBlank($normalized['vendor_external_id']);
        $normalized['collection_name'] = $this->nullIfBlank($normalized['collection_name']);
        $normalized['collection_external_id'] = $this->normalizeExternalRefId($normalized['collection_external_id'] ?? null);

        foreach (['title_ar', 'description', 'description_ar', 'image_url', 'vendor_external_id', 'collection_name'] as $field) {
            if ($normalized[$field] !== null) {
                $normalized[$field] = trim((string) $normalized[$field]);
            }
        }

        // Keep identifier values as plain strings (ids may be numeric in Excel).
        if ($normalized['external_id'] !== null) {
            $normalized['external_id'] = trim((string) $normalized['external_id']);
        }

        if ($normalized['vendor_external_id'] !== null && is_float($normalized['vendor_external_id']) && floor($normalized['vendor_external_id']) == $normalized['vendor_external_id']) {
            $normalized['vendor_external_id'] = (string) (int) $normalized['vendor_external_id'];
        }

        $normalized['raw_status'] = $normalized['status'] ?? null;
        $normalized['raw_price'] = $normalized['price'] ?? null;
        $normalized['raw_quantity'] = $normalized['quantity'] ?? null;

        $normalized['status'] = $this->normalizeStatus($normalized['status'] ?? null);
        $normalized['price'] = $this->normalizeNumber($normalized['price']);
        $normalized['quantity'] = $this->normalizeNumber($normalized['quantity']);

        if ($normalized['quantity'] !== null && $normalized['quantity'] !== '' && is_numeric($normalized['quantity']) && floor((float) $normalized['quantity']) == (float) $normalized['quantity']) {
            $normalized['quantity'] = (int) $normalized['quantity'];
        }

        return $normalized;
    }

    /**
     * Create or update a product synced from the external source.
     *
     * Lyvo keeps its own product id and SKU for linked products; external
     * identifiers are stored in external_id / external_sku.
     */
    private function saveExternalProduct(?Product $product, array $data, $vendorId, $userId)
    {
        return DB::transaction(function () use ($product, $data, $vendorId, $userId) {
            $vendorSku = trim((string) ($data['vendor_sku'] ?? ''));
            $existingSku = $product ? trim((string) $product->sku) : '';

            $attributes = [
                'vendor_id'    => $vendorId,
                'title'        => $data['title'],
                'description'  => $data['description'] ?? null,
                'price'        => $data['price'],
                'quantity'     => (int) $data['quantity'],
                'external_id'  => $data['external_id'],
                'external_sku' => $data['external_sku'],
                'external_collection_id' => $data['collection_external_id'] ?? null,
            ];

            if ($vendorSku !== '') {
                $attributes['vendor_sku'] = $vendorSku;
            } elseif (!$product) {
                $attributes['vendor_sku'] = $data['external_sku'];
            }

            if (($data['status'] ?? null) !== null) {
                $attributes['status'] = (int) $data['status'];
            }

            if ($product) {
                if ($existingSku === '') {
                    $attributes['sku'] = $data['external_sku'];
                }

                $product->fill($attributes)->save();
            } else {
                $product = Product::create($attributes + [
                    'sku'        => $data['external_sku'],
                    'created_by' => $userId,
                ]);
            }

            $this->saveTranslation($product, $data);

            return $product;
        });
    }

    /**
     * Create or update a product row inside a transaction.
     *
     * @param  array<int, string>|null  $changedFields  Receives the attributes changed by the save.
     */
    private function saveProduct(?Product $product, array $data, $vendorId, $userId, &$changedFields = null)
    {
        if (!is_array($changedFields)) {
            $changedFields = [];
        }

        // The source sheet productid and sku are stored as the external
        // identifiers. Never steal an identifier owned by another product
        // and never overwrite an existing external link with a different id.
        $sourceId = trim((string) ($data['source_id'] ?? ''));
        $externalSku = trim((string) ($data['external_sku'] ?? ''));

        if ($sourceId !== '') {
            $externalOwner = Product::where('external_id', $sourceId)->first();

            if ($externalOwner && (!$product || (int) $externalOwner->id !== (int) $product->id)) {
                throw new \RuntimeException(trans('admin.Product conflict: external ID is linked to another product.'));
            }

            if ($product && !empty($product->external_id) && (string) $product->external_id !== $sourceId) {
                throw new \RuntimeException(trans('admin.Product conflict: SKU belongs to a product linked to another external ID.'));
            }
        }

        if ($externalSku !== '') {
            $skuKey = mb_strtolower($externalSku, 'UTF-8');
            $skuOwner = Product::where(function ($query) use ($externalSku, $skuKey) {
                $query->where('external_sku', $externalSku)
                    ->orWhereRaw('LOWER(sku) = ?', [$skuKey]);
            })->first();

            if ($skuOwner && (!$product || (int) $skuOwner->id !== (int) $product->id)) {
                throw new \RuntimeException(trans('admin.Product conflict: external SKU is linked to another product.'));
            }
        }

        return DB::transaction(function () use ($product, $data, $vendorId, $userId, $sourceId, $externalSku, &$changedFields) {
            $attributes = [
                'vendor_id'   => $vendorId,
                'title'       => $data['title'],
                'description' => $data['description'] ?? null,
                'price'       => $data['price'],
                'quantity'    => (int) $data['quantity'],
                'external_collection_id' => $data['collection_ref_id'] ?? null,
            ];

            // Keep Lyvo's own product SKU stable for linked products; only set
            // it when the product is new or did not have a SKU yet.
            if (!$product || trim((string) $product->sku) === '') {
                $attributes['sku'] = $data['sku'];
            }

            // Persist the source sheet productid and sku as external identifiers.
            // Rows without an external id / sku keep any existing link.
            if ($sourceId !== '') {
                $attributes['external_id'] = $sourceId;
            }

            if ($externalSku !== '') {
                $attributes['external_sku'] = $externalSku;
            }

            // The vendor SKU comes from the sheet's vendor_sku column when
            // present. Older sheets/products fall back to the local SKU on
            // export, so existing products are not flagged for a fallback fill.
            $vendorSku = trim((string) ($data['vendor_sku'] ?? ''));

            if ($vendorSku !== '') {
                $attributes['vendor_sku'] = $vendorSku;
            } elseif (!$product) {
                $attributes['vendor_sku'] = $data['sku'];
            }

            // Only overwrite the status when the row actually provides one.
            if (($data['status'] ?? null) !== null) {
                $attributes['status'] = (int) $data['status'];
            }

            if ($product) {
                $product->fill($attributes);
                $changedFields = array_keys($product->getDirty());
                $product->save();
            } else {
                $product = Product::create($attributes + [
                    'created_by' => $userId,
                ]);
                $changedFields = array_keys($attributes);
            }

            $this->saveTranslation($product, $data, $changedFields);

            return $product;
        });
    }

    /**
     * Save the optional Arabic translation found in the import file.
     *
     * Rows without translation columns never touch an existing translation.
     */
    private function saveTranslation(Product $product, array $data, &$changedFields = null)
    {
        $title = trim((string) ($data['title_ar'] ?? ''));
        $description = trim((string) ($data['description_ar'] ?? ''));

        if ($title === '' && $description === '') {
            return;
        }

        $existing = $product->translations()->where('locale', 'ar')->first();
        $beforeTitle = $existing ? trim((string) $existing->title) : '';
        $beforeDescription = $existing ? trim((string) $existing->description) : '';

        $product->translations()->updateOrCreate(
            ['locale' => 'ar'],
            [
                'title'       => $title !== '' ? $title : null,
                'description' => $description !== '' ? $description : null,
            ]
        );

        if (is_array($changedFields)) {
            if ($beforeTitle !== $title) {
                $changedFields[] = 'title_ar';
            }

            if ($beforeDescription !== $description) {
                $changedFields[] = 'description_ar';
            }
        }
    }

    /**
     * Map internal changed attributes to external-upload change keys.
     *
     * @param  array<int, string>  $changedFields
     * @return array<int, string>
     */
    private function externalUploadChanges(array $changedFields, array $clean): array
    {
        $map = [
            'sku'                    => 'sku',
            'vendor_sku'             => 'sku',
            'title'                  => 'title',
            'description'            => 'description',
            'title_ar'               => 'title_ar',
            'description_ar'         => 'description_ar',
            'price'                  => 'price',
            'quantity'               => 'quantity',
            'status'                 => 'status',
            'external_collection_id' => 'collections',
        ];

        $changes = [];

        foreach ($changedFields as $field) {
            if (isset($map[$field])) {
                $changes[] = $map[$field];
            }
        }

        return array_values(array_unique($changes));
    }

    /**
     * Normalize the incoming row so Arabic headers / numerals / spacing are supported.
     */
    private function normalizeRow(array $row)
    {
        $normalizedKeys = [];

        foreach ($row as $key => $value) {
            $normalizedKeys[trim(mb_strtolower((string) $key, 'UTF-8'))] = $value;
        }

        $row = $normalizedKeys;

        $aliases = [
            'vendor_sku'  => ['vendor_sku', 'vendor sku', 'vendor-sku', 'vendorsku'],
            'sku'         => ['sku', 'code', 'product code', 'sku code', 'كود المنتج', 'رمز المنتج', 'الكود', 'كود'],
            'title'       => ['title', 'name', 'product name', 'name_en', 'اسم المنتج', 'العنوان', 'الاسم'],
            'title_ar'    => ['title_ar', 'title ar', 'name_ar', 'name ar', 'arabic title', 'arabic name', 'العنوان بالعربية', 'الاسم بالعربية', 'اسم المنتج بالعربية'],
            'description' => ['description', 'details', 'description_en', 'الوصف', 'الوصف التفصيلي', 'التفاصيل'],
            'description_ar' => ['description_ar', 'description ar', 'arabic description', 'الوصف بالعربية', 'الوصف العربي', 'التفاصيل بالعربية'],
            'price'       => ['price', 'السعر', 'الثمن'],
            'quantity'    => ['quantity', 'qty', 'stock', 'الكمية', 'المخزون'],
            'status'      => ['productavail', 'product_avail', 'availability', 'status', 'الحالة', 'حالة المنتج'],
            'collection_name'   => ['collectionname', 'collection_name', 'collection', 'اسم المجموعة', 'المجموعة'],
            'collection_ref_id' => ['refcollectionid', 'ref_collection_id', 'collection_ref_id', 'collection_id'],
            'source_id'         => ['productid', 'product_id', 'source_id'],
            'video_url'         => ['video_url', 'video', 'youtube_url', 'youtube', 'vimeo_url', 'vimeo', 'رابط الفيديو', 'الفيديو'],
            'image_url'   => ['image_url', 'image url', 'image', 'image link', 'mainimagelink', 'رابط الصورة', 'الصورة'],
        ];

        $normalized = [
            'sku'            => '',
            'external_sku'   => null,
            'vendor_sku'     => null,
            'title'          => '',
            'title_ar'       => null,
            'description'    => null,
            'description_ar' => null,
            'price'          => null,
            'quantity'       => 0,
            'status'         => null,
            'collection_name'   => null,
            'collection_ref_id' => null,
            'source_id'         => null,
            'video_url'         => null,
            'image_url'      => null,
            'image_urls'     => [],
        ];

        foreach ($aliases as $field => $keys) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $row)) {
                    $normalized[$field] = $row[$key];
                    break;
                }
            }
        }

        $normalized['image_urls'] = $this->extractImageUrls($row);
        if (!$normalized['image_urls']) {
            $fallbackImage = $this->nullIfBlank($normalized['image_url'] ?? null);
            if ($fallbackImage !== null) {
                $normalized['image_urls'] = [$fallbackImage];
            }
        }
        $normalized['image_url'] = $normalized['image_urls'][0] ?? null;

        $normalized['sku'] = mb_strtoupper(trim((string) $normalized['sku']), 'UTF-8');
        // Keep the SKU exactly as sent by the source system (before any local fallback).
        $normalized['external_sku'] = $normalized['sku'] === '' ? null : $normalized['sku'];
        $normalized['vendor_sku'] = $this->nullIfBlank($normalized['vendor_sku'] ?? null);
        if ($normalized['vendor_sku'] !== null) {
            $normalized['vendor_sku'] = mb_strtoupper(trim((string) $normalized['vendor_sku']), 'UTF-8');
        }
        $normalized['title'] = trim((string) $normalized['title']);
        $normalized['title_ar'] = $this->nullIfBlank($normalized['title_ar']);
        $normalized['description'] = $this->nullIfBlank($normalized['description']);
        $normalized['description_ar'] = $this->nullIfBlank($normalized['description_ar']);
        $normalized['image_url'] = $this->nullIfBlank($normalized['image_url']);

        if ($normalized['title_ar'] !== null) {
            $normalized['title_ar'] = trim((string) $normalized['title_ar']);
        }

        if ($normalized['description'] !== null) {
            $normalized['description'] = trim((string) $normalized['description']);
        }

        if ($normalized['description_ar'] !== null) {
            $normalized['description_ar'] = trim((string) $normalized['description_ar']);
        }

        if ($normalized['image_url'] !== null) {
            $normalized['image_url'] = trim((string) $normalized['image_url']);
        }

        $normalized['video_url'] = $this->nullIfBlank($normalized['video_url'] ?? null);

        if ($normalized['video_url'] !== null) {
            $normalized['video_url'] = trim((string) $normalized['video_url']);
        }

        $normalized['status'] = $this->normalizeStatus($normalized['status'] ?? null);
        $normalized['collection_name'] = $this->nullIfBlank($normalized['collection_name'] ?? null);
        $normalized['source_id'] = $this->nullIfBlank($normalized['source_id'] ?? null);

        if ($normalized['collection_name'] !== null) {
            $normalized['collection_name'] = trim((string) $normalized['collection_name']);
        }

        $refId = $normalized['collection_ref_id'] ?? null;
        $normalized['collection_ref_id'] = $this->normalizeExternalRefId($refId);

        // Source sheets without a SKU fall back to their product id (P-{id}).
        if ($normalized['sku'] === '' && !empty($normalized['source_id'])) {
            $fallback = preg_replace('/[^A-Za-z0-9\-]+/', '-', (string) $normalized['source_id']) ?? '';

            $normalized['sku'] = 'P-' . mb_strtoupper(trim($fallback, '-'), 'UTF-8');
        }

        $normalized['price'] = $this->normalizeNumber($normalized['price']);
        $normalized['quantity'] = $this->normalizeNumber($normalized['quantity']);

        if ($normalized['quantity'] === null || $normalized['quantity'] === '') {
            $normalized['quantity'] = 0;
        }

        return $normalized;
    }

    /**
     * Map free-text availability values (Active/Inactive, نشط/غير نشط, 1/0) to 1/0.
     */
    private function normalizeStatus($value)
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $status = mb_strtolower(trim((string) $value), 'UTF-8');

        if (in_array($status, ['active', '1', 'نشط', 'مفعّل', 'مفعل'], true)) {
            return Product::STATUS_ACTIVE;
        }

        if (in_array($status, ['inactive', 'draft', '0', 'غير نشط', 'معطل'], true)) {
            return Product::STATUS_INACTIVE;
        }

        return null;
    }

    /**
     * Link the product to the imported collection whose external id matches
     * the row's refcollectionid. Taxonomy is never guessed or created here:
     * an unknown reference only produces a warning and the product is
     * imported without a link.
     */
    private function attachCollection(Product $product, array $clean, $rowNumber, array &$summary)
    {
        $refId = $this->normalizeExternalRefId($clean['collection_ref_id'] ?? $clean['collection_external_id'] ?? null);

        if ($refId === null) {
            return;
        }

        try {
            $collectionId = $this->resolveCollectionId($refId);

            if ($collectionId) {
                $product->collections()->syncWithoutDetaching([$collectionId]);

                return;
            }

            $summary['warnings'][] = [
                'row'     => $rowNumber,
                'title'   => (string) ($clean['title'] ?? ''),
                'message' => trans('admin.Collection not found for refcollectionid :id', ['id' => $refId]),
            ];
        } catch (\Throwable $e) {
            $summary['warnings'][] = [
                'row'     => $rowNumber,
                'title'   => (string) ($clean['title'] ?? ''),
                'message' => trans('admin.Collection import failed') . ': ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Attach a YouTube/Vimeo video link from the import row to the product.
     * Invalid links become warnings so the product itself still imports.
     */
    private function attachVideo(Product $product, array $clean, $rowNumber, array &$summary)
    {
        try {
            $url = trim((string) $clean['video_url']);
            $parsed = ProductVideo::parse($url);

            if (!$parsed) {
                throw new \RuntimeException(trans('admin.Only YouTube and Vimeo links are supported.'));
            }

            $exists = $product->videos()
                ->where('provider', $parsed['provider'])
                ->where('video_id', $parsed['video_id'])
                ->exists();

            if (!$exists) {
                $product->videos()->create([
                    'url'        => $url,
                    'provider'   => $parsed['provider'],
                    'video_id'   => $parsed['video_id'],
                    'sort_order' => (int) $product->videos()->max('sort_order') + 1,
                ]);
            }
        } catch (\Throwable $e) {
            $summary['warnings'][] = [
                'row'     => $rowNumber,
                'title'   => $clean['title'],
                'message' => trans('admin.Video import failed') . ': ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Resolve the imported collection (level 3) by its external id only.
     * Name matching is intentionally not used.
     */
    private function resolveCollectionId($refId)
    {
        return Collection::where('external_id', (string) $refId)->value('id');
    }

    /**
     * Normalize an external taxonomy reference (refcollectionid) to a plain
     * string, keeping numeric ids stable whether Excel sent a number or text.
     */
    private function normalizeExternalRefId($value)
    {
        if ($value === null) {
            return null;
        }

        if (is_float($value) && is_finite($value) && floor($value) == $value) {
            return (string) (int) $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function nullIfBlank($value)
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Convert Arabic-Indic digits and common separators into a plain number string.
     */
    private function normalizeNumber($value)
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $value = trim((string) $value);

        $value = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٫' => '.', '٬' => '', '،' => '',
        ]);

        // Remove thousands separators / spaces, keep dot as the decimal separator.
        $value = str_replace([',', ' '], '', $value);

        return $value;
    }

    /**
     * Queue every image URL found on the row for asynchronous download.
     */
    private function queueImages(Product $product, array $clean, $importId = null)
    {
        $urls = (array) ($clean['image_urls'] ?? []);

        if (!$urls && !empty($clean['image_url'])) {
            $urls = [$clean['image_url']];
        }

        if (!$urls) {
            return;
        }

        $this->imageImports->queueForProduct(
            $product,
            $urls,
            $importId ? (int) $importId : null
        );
    }

    /**
     * Collect every image URL from image columns and split comma / semicolon /
     * newline separated values inside a cell.
     *
     * @return array<int, string>
     */
    private function extractImageUrls(array $row): array
    {
        $urls = [];

        foreach ($row as $key => $value) {
            if (!$this->isImageColumnKey((string) $key)) {
                continue;
            }

            $this->appendImageUrls($urls, $value);
        }

        return array_values(array_unique($urls));
    }

    private function appendImageUrls(array &$urls, $value): void
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                $this->appendImageUrls($urls, $item);
            }

            return;
        }

        $parts = preg_split('/[\r\n,;،]+/u', (string) $value) ?: [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part !== '') {
                $urls[] = $part;
            }
        }
    }

    /**
     * Detect a single image column or numbered extra image columns
     * (image_url, image_url_2, image_1, MainImageLink2, gallery_image_3 ...).
     */
    private function isImageColumnKey(string $key): bool
    {
        $key = trim(mb_strtolower($key, 'UTF-8'));

        if ($key === '') {
            return false;
        }

        if (in_array($key, ['رابط الصورة', 'الصورة', 'روابط الصور', 'الصور'], true)) {
            return true;
        }

        if (preg_match('/^(روابط|رابط)?\s*(ال)?صور(ة)?\s*\d*$/u', $key)) {
            return true;
        }

        $compact = str_replace([' ', '_', '-'], '', $key);

        if (in_array($compact, [
            'image', 'images', 'imageurl', 'imageurls', 'imagelink', 'imagelinks',
            'mainimage', 'mainimages', 'mainimageurl', 'mainimageurls',
            'mainimagelink', 'mainimagelinks', 'galleryimage', 'galleryimages',
            'extraimage', 'extraimages', 'additionalimage', 'additionalimages',
            'productimage', 'productimages', 'productimagelink', 'subimage', 'subimages',
        ], true)) {
            return true;
        }

        return (bool) preg_match('/^(image|mainimage|galleryimage|extraimage|additionalimage|productimage|subimage)(url|urls|link|links)?\d+$/', $compact);
    }

    /**
     * Save the before/after snapshot of a product touched by an import.
     */
    private function trackChange($importId, ?array $beforeSnapshot, Product $product, $rowNumber, $isNew)
    {
        if (!$importId) {
            return;
        }

        $afterSnapshot = $this->history->snapshotProduct($product);

        $this->history->recordChange(
            (int) $importId,
            $product->id,
            (int) $rowNumber,
            $isNew ? 'created' : 'updated',
            $isNew ? null : $beforeSnapshot,
            $afterSnapshot
        );
    }

    private function log($id, $description, $userId = null)
    {
        $this->ActivityLogsService->insert([
            'subject_id'   => $id,
            'subject_type' => 'App\Models\Product',
            'description'  => $description,
            'causer_id'    => $userId ?: auth('user')->id(),
            'causer_type'  => 'App\Models\User',
            'properties'   => null,
        ]);
    }
}
