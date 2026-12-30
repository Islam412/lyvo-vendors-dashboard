<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\products\createRequest;
use App\Http\Requests\products\editRequest;
use App\Jobs\ProcessProductImportChunk;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\ProductImportItem;
use App\Models\ProductVideo;
use App\Models\Vendor;
use App\Services\ActivityLogsService;
use App\Services\AdminNotificationService;
use App\Services\ProductImageNaming;
use App\Services\ProductImageRenamer;
use App\Services\ProductExternalUploadService;
use App\Services\ProductImageUploadService;
use App\Services\ProductImportService;
use App\Services\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    protected $ActivityLogsService;
    protected $AdminNotificationService;
    protected $ProductImportService;
    protected $ProductExternalUploadService;
    protected $ProductImageUploadService;
    protected $ProductImageRenamer;

    public function __construct(
        ActivityLogsService $ActivityLogsService,
        AdminNotificationService $AdminNotificationService,
        ProductImportService $ProductImportService,
        ProductImageUploadService $ProductImageUploadService,
        ProductImageRenamer $ProductImageRenamer,
        ProductExternalUploadService $ProductExternalUploadService
    ) {
        $this->ActivityLogsService = $ActivityLogsService;
        $this->AdminNotificationService = $AdminNotificationService;
        $this->ProductImportService = $ProductImportService;
        $this->ProductExternalUploadService = $ProductExternalUploadService;
        $this->ProductImageUploadService = $ProductImageUploadService;
        $this->ProductImageRenamer = $ProductImageRenamer;

        $this->middleware('permissionMiddleware:read-products')->only(['index', 'show', 'exportExternalUpload']);
        $this->middleware('permissionMiddleware:create-products')->only(['create', 'store', 'importView', 'import', 'importStart', 'importProgress', 'importTemplate']);
        $this->middleware('permissionMiddleware:update-products')->only(['edit', 'update', 'completeExternalUpload']);
        $this->middleware('permissionMiddleware:delete-products')->only('destroy');
    }

    public function index(Request $request)
    {
        $user = auth('user')->user();

        $query = Product::with(['vendor', 'images', 'translations', 'collections.parentCollection.category']);
        $query->withCount('videos');
        $query->withCount([
            'imageImports as pending_image_imports_count' => function ($imageImports) {
                $imageImports->whereIn('status', [
                    \App\Models\ProductImageImport::STATUS_PENDING,
                    \App\Models\ProductImageImport::STATUS_PROCESSING,
                ]);
            },
            'imageImports as failed_image_imports_count' => function ($imageImports) {
                $imageImports->where('status', \App\Models\ProductImageImport::STATUS_FAILED);
            },
        ]);

        if ($user->isVendor()) {
            $query->forVendor($user->vendor->id);
        } elseif ($request->vendor_id) {
            $query->where('vendor_id', $request->vendor_id);
        }

        if ($request->title) {
            $search = '%' . $request->title . '%';

            $query->where(function ($query) use ($search) {
                $query->where('title', 'like', $search)
                    ->orWhereHas('translations', function ($translations) use ($search) {
                        $translations->where('title', 'like', $search);
                    });
            });
        }

        if ($request->sku) {
            $query->where('sku', 'like', '%' . $request->sku . '%');
        }

        if ($request->quantity_min !== null && $request->quantity_min !== '') {
            $query->where('quantity', '>=', (int) $request->quantity_min);
        }

        if ($request->quantity_max !== null && $request->quantity_max !== '') {
            $query->where('quantity', '<=', (int) $request->quantity_max);
        }

        if ($request->filled('missing')) {
            switch ($request->missing) {
                case 'image':
                    $query->where(function ($sub) {
                        $sub->whereNull('image')->orWhere('image', '');
                    })->whereDoesntHave('images');
                    break;
                case 'translation':
                    $query->whereDoesntHave('translations', function ($sub) {
                        $sub->where('locale', 'ar')
                            ->whereNotNull('title')
                            ->where('title', '<>', '');
                    });
                    break;
                case 'sku':
                    $query->where(function ($sub) {
                        $sub->whereNull('sku')->orWhere('sku', '');
                    });
                    break;
                case 'price':
                    $query->where('price', '<=', 0);
                    break;
                case 'failed_image':
                    $query->hasFailedImageImports();
                    break;
            }
        }

        if ($request->filled('image_import')) {
            switch ((string) $request->image_import) {
                case 'pending':
                    $query->hasPendingImageImports();
                    break;
                case 'failed':
                    $query->hasFailedImageImports();
                    break;
            }
        }

        $statsQuery = clone $query;
        $stats = [
            'all'            => (clone $statsQuery)->count(),
            'active'         => (clone $statsQuery)->where('status', Product::STATUS_ACTIVE)->count(),
            'draft'          => (clone $statsQuery)->where('status', Product::STATUS_INACTIVE)->count(),
            'pending_upload' => (clone $statsQuery)->pendingExternalUpload()->count(),
            'pending_create' => (clone $statsQuery)->externalUploadCreate()->count(),
            'pending_update' => (clone $statsQuery)->externalUploadUpdate()->count(),
            'image_import_failed' => (clone $statsQuery)->hasFailedImageImports()->count(),
            'image_import_pending' => (clone $statsQuery)->hasPendingImageImports()->count(),
        ];

        if ($request->filled('external_upload')) {
            switch ((string) $request->external_upload) {
                case 'pending':
                    $query->pendingExternalUpload();
                    break;
                case 'create':
                    $query->externalUploadCreate();
                    break;
                case 'update':
                    $query->externalUploadUpdate();
                    break;
            }
        }

        if ($request->filled('status') && in_array((string) $request->status, ['0', '1'], true)) {
            $query->where('status', (int) $request->status);
        }

        $products = $query->latest()->paginate(12)->withQueryString();

        $vendors = $user->isVendor() ? collect() : Vendor::orderBy('name')->get();

        return view('Dashboard.products.index')->with([
            'products' => $products,
            'vendors'  => $vendors,
            'stats'    => $stats,
        ]);
    }

    public function show($id)
    {
        $product = Product::with([
            'vendor',
            'images',
            'translations',
            'videos',
            'collections.parentCollection.category',
            'externalUploadCompletedBy',
            'imageImports' => function ($imageImports) {
                $imageImports->orderBy('position')->orderBy('id');
            },
        ])->findOrFail($id);

        $this->authorizeOwnership($product);

        return view('Dashboard.products.show')->with([
            'data' => $product,
        ]);
    }

    public function create()
    {
        $user = auth('user')->user();

        return view('Dashboard.products.create')->with([
            'vendors'             => $user->isVendor() ? collect() : Vendor::orderBy('name')->get(),
            'taxonomyCategories'  => $this->taxonomyCategories(),
        ]);
    }

    public function store(createRequest $request)
    {
        $user = auth('user')->user();
        $vendorId = $user->isVendor() ? $user->vendor->id : $request->vendor_id;

        $product = DB::transaction(function () use ($request, $user, $vendorId) {
            $product = Product::create([
                'vendor_id'   => $vendorId,
                'customer'    => $request->input('customer'),
                'sku'         => $request->sku,
                'vendor_sku'  => $request->filled('vendor_sku')
                    ? mb_strtoupper(trim((string) $request->input('vendor_sku')), 'UTF-8')
                    : $request->sku,
                'title'       => $request->title,
                'description' => $request->description,
                'type'        => $request->input('type'),
                'price'       => $request->price,
                'currency'    => $request->filled('currency') ? $request->currency : 'EGP',
                'quantity'    => $request->quantity,
                'status'      => $request->filled('status') ? (int) $request->status : Product::STATUS_ACTIVE,
                'sale_status' => $request->filled('sale_status') ? (int) $request->sale_status : Product::SALE_STATUS_NOT_ON_SALE,
                'variants'    => $request->filled('variants') ? (int) $request->variants : 0,
                'sort_index'  => $request->filled('sort_index') ? (int) $request->sort_index : 0,
                'created_by'  => $user->id,
            ]);

            $this->syncTranslations($product, $request);
            $this->syncCollections($product, $request);
            $this->syncVideos($product, $request);
            $this->syncImages($product, $request);

            if ($user->isVendor()) {
                $this->ProductExternalUploadService->markPending(
                    $product,
                    ProductExternalUploadService::ACTION_CREATE,
                    [],
                    $user
                );
            }

            return $product;
        });

        $this->log($product->id, 'create');
        $this->AdminNotificationService->productCreated($product, $user);

        return redirect(route('dashboard.products.index'))->with('success', trans('admin.success'));
    }

    public function importView()
    {
        $user = auth('user')->user();

        return view('Dashboard.products.import')->with([
            'vendors' => $user->isVendor() ? collect() : Vendor::orderBy('name')->get(),
        ]);
    }

    public function import(Request $request)
    {
        $user = auth('user')->user();

        $rules = [
            'rows' => 'required|array|min:1|max:' . ProductImportService::MAX_ROWS,
        ];

        if (!$user->isVendor()) {
            $rules['vendor_id'] = 'required|exists:vendors,id';
        }

        $request->validate($rules);

        $vendorId = $user->isVendor() ? $user->vendor->id : (int) $request->vendor_id;

        $result = $this->ProductImportService->import(
            (array) $request->input('rows', []),
            $vendorId,
            $user
        );

        $this->AdminNotificationService->productsImported($vendorId, $user, $result);

        return response()->json(array_merge(['status' => 'success'], $result));
    }

    /**
     * Start an asynchronous product import: rows are stored and processed by
     * queued chunk jobs while the browser follows the live progress.
     */
    public function importStart(Request $request)
    {
        $user = auth('user')->user();

        $rules = [
            'rows'      => 'required|array|min:1|max:' . ProductImportService::MAX_ROWS,
            'file_name' => 'nullable|string|max:255',
        ];

        if (!$user->isVendor()) {
            $rules['vendor_id'] = 'required|exists:vendors,id';
        }

        $request->validate($rules);

        $vendorId = $user->isVendor() ? $user->vendor->id : (int) $request->vendor_id;
        $rows = array_values((array) $request->input('rows', []));
        $fileName = trim((string) $request->input('file_name', ''));

        $import = DB::transaction(function () use ($rows, $vendorId, $user, $fileName) {
            $import = ProductImport::create([
                'vendor_id'  => $vendorId,
                'user_id'    => $user->id,
                'file_name'  => $fileName !== '' ? mb_substr($fileName, 0, 255) : null,
                'token'      => Str::random(48),
                'status'     => ProductImport::STATUS_PENDING,
                'can_update' => $user->has_permission('update-products'),
                'total_rows' => count($rows),
            ]);

            $now = now();
            $items = [];

            foreach ($rows as $index => $row) {
                $items[] = [
                    'product_import_id' => $import->id,
                    'row_number'        => $index + 2,
                    'payload'           => json_encode(is_array($row) ? $row : [], JSON_UNESCAPED_UNICODE),
                    'status'            => ProductImportItem::STATUS_PENDING,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];

                if (count($items) >= 500) {
                    ProductImportItem::insert($items);
                    $items = [];
                }
            }

            if ($items) {
                ProductImportItem::insert($items);
            }

            return $import;
        });

        ProcessProductImportChunk::dispatch($import->id);

        return response()->json([
            'status'       => 'success',
            'import_id'    => $import->id,
            'token'        => $import->token,
            'total'        => (int) $import->total_rows,
            'progress_url' => route('dashboard.products.import.progress', $import->id),
        ]);
    }

    /**
     * Return the current state of an import (used by the polling fallback and
     * to fetch the final error/warning details).
     */
    public function importProgress($id)
    {
        $user = auth('user')->user();

        $import = ProductImport::with(['items' => function ($query) {
            $query->where(function ($query) {
                $query->where('status', ProductImportItem::STATUS_FAILED)
                    ->orWhereNotNull('warnings');
            });
        }])->findOrFail($id);

        if ($user->isVendor() && (int) $import->vendor_id !== (int) $user->vendor->id) {
            abort(403);
        }

        $errors = [];
        $warnings = [];

        foreach ($import->items as $item) {
            if ($item->status === ProductImportItem::STATUS_FAILED) {
                $errors[] = [
                    'row'     => $item->row_number,
                    'title'   => $item->title,
                    'message' => $item->message,
                ];
            }

            foreach ((array) ($item->warnings ?? []) as $warning) {
                $warnings[] = $warning;
            }
        }

        return response()->json([
            'status'        => 'success',
            'import_id'     => $import->id,
            'state'         => $import->status,
            'total'         => (int) $import->total_rows,
            'processed'     => (int) $import->processed_rows,
            'created'       => (int) $import->created_count,
            'updated'       => (int) $import->updated_count,
            'failed'        => (int) $import->failed_count,
            'warning_count' => (int) $import->warning_count,
            'warnings'      => $warnings,
            'errors'        => $errors,
            'percent'       => $import->progressPercent(),
            'finished'      => $import->isFinished(),
            'error_message' => $import->error_message,
            'file_name'     => $import->file_name,
        ]);
    }

    public function importTemplate()
    {
        $content = SimpleXlsx::build('Sheet1', [
            ProductImportService::TEMPLATE_HEADERS,
            ProductImportService::TEMPLATE_SAMPLE,
        ]);

        return response($content, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="products_import_template.xlsx"',
            'Content-Length'      => strlen($content),
        ]);
    }

    public function imageUploadView()
    {
        $this->authorizeImageUploader();

        $user = auth('user')->user();

        return view('Dashboard.products.images')->with([
            'vendors' => $user->isVendor() ? collect() : Vendor::orderBy('name')->get(),
        ]);
    }

    public function uploadImages(Request $request)
    {
        $this->authorizeImageUploader();

        $user = auth('user')->user();

        $rules = [
            'images'   => 'required|array|min:1|max:100',
            'images.*' => 'required|file|mimes:jpg,jpeg,png,gif,webp,bmp|max:4096',
        ];

        if (!$user->isVendor()) {
            $rules['vendor_id'] = 'required|exists:vendors,id';
        }

        $request->validate($rules);

        $vendorId = $user->isVendor() ? $user->vendor->id : (int) $request->vendor_id;

        $result = $this->ProductImageUploadService->upload(
            (array) $request->file('images', []),
            $vendorId,
            $user
        );

        return response()->json(array_merge(['status' => 'success'], $result));
    }

    private function authorizeImageUploader()
    {
        $user = auth('user')->user();

        if (!$user->has_any_permissions(['create-products', 'update-products'])) {
            abort(403);
        }
    }

    public function edit($id)
    {
        $product = Product::with(['images', 'translations', 'collections'])->findOrFail($id);

        $this->authorizeOwnership($product);

        $user = auth('user')->user();

        return view('Dashboard.products.edit')->with([
            'data'               => $product,
            'vendors'            => $user->isVendor() ? collect() : Vendor::orderBy('name')->get(),
            'taxonomyCategories' => $this->taxonomyCategories(),
        ]);
    }

    public function update($id, editRequest $request)
    {
        $product = Product::with('images')->findOrFail($id);

        $this->authorizeOwnership($product);

        $user = auth('user')->user();
        $importantChanges = [];

        DB::transaction(function () use ($product, $request, $user, &$importantChanges) {
            $watchedFields = ['title', 'sku', 'price', 'quantity'];
            $before = $product->only($watchedFields);
            $previousSku = $product->sku;
            $uploadBefore = $user->isVendor() ? $this->vendorUploadSnapshot($product) : null;

            $previousVendorSku = $product->vendor_sku;
            $product->sku         = $request->sku;

            if ($request->filled('vendor_sku')) {
                $product->vendor_sku = mb_strtoupper(trim((string) $request->input('vendor_sku')), 'UTF-8');
            } elseif (trim((string) $product->vendor_sku) === '' || (string) $previousVendorSku === (string) $previousSku) {
                // Keep vendor_sku aligned with the local SKU unless it was
                // explicitly set to a different value by an import/API.
                $product->vendor_sku = $product->sku;
            }

            $product->title       = $request->title;
            $product->description = $request->description;
            $product->price       = $request->price;
            $product->quantity    = $request->quantity;

            if ($request->filled('status')) {
                $product->status = (int) $request->status;
            }

            if ($request->has('customer')) {
                $product->customer = $request->input('customer');
            }

            if ($request->has('type')) {
                $product->type = $request->input('type');
            }

            if ($request->filled('sale_status')) {
                $product->sale_status = (int) $request->sale_status;
            }

            if ($request->filled('variants')) {
                $product->variants = (int) $request->variants;
            }

            if ($request->filled('currency')) {
                $product->currency = $request->currency;
            }

            if ($request->filled('sort_index')) {
                $product->sort_index = (int) $request->sort_index;
            }

            if (!$user->isVendor() && $request->filled('vendor_id')) {
                $product->vendor_id = $request->vendor_id;
            }

            $product->save();

            $this->syncTranslations($product, $request);
            $this->syncCollections($product, $request);
            $this->syncVideos($product, $request);

            // Keep the changes from this save; syncImages() performs another save.
            foreach ($watchedFields as $field) {
                if ((string) $before[$field] !== (string) $product->{$field}) {
                    $importantChanges[] = $field;
                }
            }

            // Follow the new SKU in the file names before adding/reordering images.
            if ((string) $previousSku !== (string) $product->sku) {
                $this->ProductImageRenamer->renameProduct($product);
            }

            $this->syncImages($product, $request);

            if ($user->isVendor() && $uploadBefore !== null) {
                $changes = $this->vendorUploadChanges($product, $uploadBefore);

                if (!empty($changes)) {
                    $this->ProductExternalUploadService->markPending(
                        $product,
                        $this->ProductExternalUploadService->resolveVendorAction($product),
                        $changes,
                        $user
                    );
                }
            }

            return $product;
        });

        $this->log($product->id, 'update');
        $this->AdminNotificationService->productUpdated($product, $user, $importantChanges);

        return redirect(route('dashboard.products.index'))->with('success', trans('admin.success'));
    }

    public function destroy($id)
    {
        $product = Product::with('images')->findOrFail($id);

        $this->authorizeOwnership($product);

        foreach ($product->images as $image) {
            Storage::disk('public')->delete($image->path);
        }

        $product->delete();

        $this->log($id, 'delete');

        return redirect()->back()->with('success', trans('admin.success'));
    }

    /**
     * Export pending products (or explicitly selected products) as an XLSX file
     * matching the external system products sheet columns.
     */
    public function exportExternalUpload(Request $request)
    {
        $user = auth('user')->user();

        $query = Product::with(['vendor', 'translations', 'collections', 'images', 'primaryImage']);

        if ($user->isVendor()) {
            $query->forVendor($user->vendor->id);
        } elseif ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->vendor_id);
        }

        if ($request->filled('ids')) {
            $ids = $request->input('ids');
            $ids = is_array($ids) ? $ids : explode(',', (string) $ids);
            $ids = array_values(array_filter(array_map('intval', $ids)));
            $query->whereIn('id', $ids ?: [0]);
        } else {
            $query->pendingExternalUpload();

            if ($request->filled('external_upload')) {
                if ((string) $request->external_upload === 'create') {
                    $query->where('external_upload_action', Product::EXTERNAL_UPLOAD_ACTION_CREATE);
                } elseif ((string) $request->external_upload === 'update') {
                    $query->where('external_upload_action', Product::EXTERNAL_UPLOAD_ACTION_UPDATE);
                }
            }

            if ($request->filled('title')) {
                $search = '%' . $request->title . '%';
                $query->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', $search)
                        ->orWhereHas('translations', function ($translations) use ($search) {
                            $translations->where('title', 'like', $search);
                        });
                });
            }

            if ($request->filled('sku')) {
                $query->where('sku', 'like', '%' . $request->sku . '%');
            }

            if ($request->quantity_min !== null && $request->quantity_min !== '') {
                $query->where('quantity', '>=', (int) $request->quantity_min);
            }

            if ($request->quantity_max !== null && $request->quantity_max !== '') {
                $query->where('quantity', '<=', (int) $request->quantity_max);
            }

            if ($request->filled('missing')) {
                switch ($request->missing) {
                    case 'image':
                        $query->where(function ($sub) {
                            $sub->whereNull('image')->orWhere('image', '');
                        })->whereDoesntHave('images');
                        break;
                    case 'translation':
                        $query->whereDoesntHave('translations', function ($sub) {
                            $sub->where('locale', 'ar')
                                ->whereNotNull('title')
                                ->where('title', '<>', '');
                        });
                        break;
                    case 'sku':
                        $query->where(function ($sub) {
                            $sub->whereNull('sku')->orWhere('sku', '');
                        });
                        break;
                    case 'price':
                        $query->where('price', '<=', 0);
                        break;
                }
            }
        }

        $rows = $this->ProductExternalUploadService->exportRows($query->orderBy('id')->get());
        $content = SimpleXlsx::build('Sheet1', $rows);
        $filename = 'external_upload_' . now()->format('Ymd_His') . '.xlsx';

        return response($content, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length'      => strlen($content),
        ]);
    }

    /**
     * Mark selected products as uploaded to the external system (admin only).
     */
    public function completeExternalUpload(Request $request)
    {
        $user = auth('user')->user();

        if ($user->isVendor()) {
            abort(403);
        }

        $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:products,id',
        ]);

        $count = $this->ProductExternalUploadService->markCompletedMany(
            array_map('intval', (array) $request->input('ids', [])),
            $user
        );

        return redirect()->back()->with(
            'success',
            trans('admin.Marked :count products as uploaded to the external system.', ['count' => $count])
        );
    }

    /**
     * Capture the fields a vendor edit can affect so we can flag only real changes.
     */
    private function vendorUploadSnapshot(Product $product): array
    {
        $translation = $product->translations()->where('locale', 'ar')->first();

        return [
            'fields' => $product->only([
                'sku', 'title', 'description', 'price', 'quantity', 'status',
                'customer', 'type', 'sale_status', 'variants', 'currency', 'sort_index',
            ]),
            'title_ar'       => $translation ? (string) $translation->title : '',
            'description_ar' => $translation ? (string) $translation->description : '',
            'collections'    => $product->collections()->pluck('collections.id')
                ->map(function ($id) { return (int) $id; })
                ->sort()
                ->values()
                ->all(),
            'images' => $product->images()->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'path', 'is_primary', 'sort_order'])
                ->map(function ($image) {
                    return [(int) $image->id, (string) $image->path, (int) $image->is_primary, (int) $image->sort_order];
                })
                ->all(),
            'videos' => $product->videos()->orderBy('sort_order')->orderBy('id')
                ->get(['url', 'title'])
                ->map(function ($video) {
                    return [(string) $video->url, (string) $video->title];
                })
                ->all(),
        ];
    }

    /**
     * Compare a vendor edit against the snapshot and return changed field keys.
     *
     * @return array<int, string>
     */
    private function vendorUploadChanges(Product $product, array $before): array
    {
        $normalize = function ($value) {
            return trim((string) ($value ?? ''));
        };

        $changes = [];

        foreach ($before['fields'] as $field => $value) {
            if ($normalize($value) !== $normalize($product->{$field})) {
                $changes[] = $field;
            }
        }

        $translation = $product->translations()->where('locale', 'ar')->first();
        $afterTitleAr = $translation ? (string) $translation->title : '';
        $afterDescriptionAr = $translation ? (string) $translation->description : '';

        if ($normalize($before['title_ar']) !== $normalize($afterTitleAr)) {
            $changes[] = 'title_ar';
        }

        if ($normalize($before['description_ar']) !== $normalize($afterDescriptionAr)) {
            $changes[] = 'description_ar';
        }

        $collections = $product->collections()->pluck('collections.id')
            ->map(function ($id) { return (int) $id; })
            ->sort()
            ->values()
            ->all();

        if ($collections !== $before['collections']) {
            $changes[] = 'collections';
        }

        $images = $product->images()->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'path', 'is_primary', 'sort_order'])
            ->map(function ($image) {
                return [(int) $image->id, (string) $image->path, (int) $image->is_primary, (int) $image->sort_order];
            })
            ->all();

        if ($images !== $before['images']) {
            $changes[] = 'images';
        }

        $videos = $product->videos()->orderBy('sort_order')->orderBy('id')
            ->get(['url', 'title'])
            ->map(function ($video) {
                return [(string) $video->url, (string) $video->title];
            })
            ->all();

        if ($videos !== $before['videos']) {
            $changes[] = 'videos';
        }

        return array_values(array_unique($changes));
    }

    /**
     * Make sure a vendor can only touch his own products.
     */
    private function authorizeOwnership($product)
    {
        $user = auth('user')->user();

        if ($user->isVendor() && (int) $product->vendor_id !== (int) $user->vendor->id) {
            abort(403);
        }
    }

    /**
     * Active taxonomy (Category -> Parent Collection -> Collection) used by
     * the product form's collections select.
     */
    private function taxonomyCategories()
    {
        return Category::active()
            ->with(['parentCollections' => function ($parentCollections) {
                $parentCollections->active()
                    ->with(['collections' => function ($collections) {
                        $collections->active()->orderBy('id');
                    }])
                    ->orderBy('id');
            }])
            ->orderBy('id')
            ->get()
            ->filter(function ($category) {
                return $category->parentCollections
                    ->filter(function ($parentCollection) {
                        return $parentCollection->collections->isNotEmpty();
                    })
                    ->isNotEmpty();
            })
            ->values();
    }

    /**
     * Attach the selected collections to the product (many-to-many).
     */
    private function syncCollections(Product $product, Request $request)
    {
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('collections', []))));

        $product->collections()->sync(array_filter($ids));
    }


    /**
     * Replace the product videos with the submitted YouTube/Vimeo links.
     *
     * The form always submits the full list (rows removed in the UI are
     * deleted), so an empty submission clears all videos.
     */
    private function syncVideos(Product $product, Request $request)
    {
        $product->videos()->delete();

        $sort = 0;

        foreach ((array) $request->input('videos', []) as $item) {
            $url = trim((string) ($item['url'] ?? ''));

            if ($url === '') {
                continue;
            }

            $parsed = ProductVideo::parse($url);

            if (!$parsed) {
                continue; // Already rejected by request validation.
            }

            $product->videos()->create([
                'url'        => $url,
                'provider'   => $parsed['provider'],
                'video_id'   => $parsed['video_id'],
                'title'      => trim((string) ($item['title'] ?? '')) ?: null,
                'sort_order' => $sort++,
            ]);
        }
    }

    /**
     * Persist the optional Arabic translation for a product.
     *
     * The primary English text stays in products.title / products.description so
     * every existing feature (import matching, notifications, listing) keeps working.
     */
    private function syncTranslations(Product $product, Request $request)
    {
        $title = trim((string) $request->input('title_ar'));
        $description = $request->input('description_ar');
        $description = is_string($description) ? trim($description) : '';

        if ($title === '' && $description === '') {
            $product->translations()->where('locale', 'ar')->delete();

            return;
        }

        $product->translations()->updateOrCreate(
            ['locale' => 'ar'],
            [
                'title'       => $title !== '' ? $title : null,
                'description' => $description !== '' ? $description : null,
            ]
        );
    }

    /**
     * Persist the uploaded images and reconcile order / primary image.
     */
    private function syncImages(Product $product, Request $request)
    {
        // Remove images explicitly deleted by the user.
        foreach ((array) $request->input('remove_images', []) as $imageId) {
            $image = $product->images()->where('id', $imageId)->first();

            if ($image) {
                Storage::disk('public')->delete($image->path);
                $image->delete();
            }
        }

        $files = $request->file('images', []);

        if ($files instanceof \Illuminate\Http\UploadedFile) {
            $files = [$files];
        }

        $files = array_values((array) $files);
        $order = (array) $request->input('gallery_order', []);
        $primaryKey = $request->input('primary_key');

        $sort = 0;

        if (empty($order)) {
            // Graceful fallback when the uploader javascript is not available.
            foreach ($files as $index => $file) {
                $this->createImage($product, $file, $sort === 0, $sort);
                $sort++;
            }
        } else {
            foreach ($order as $key) {
                if (strpos($key, 'existing:') === 0) {
                    $imageId = (int) substr($key, 9);
                    $image = $product->images()->where('id', $imageId)->first();

                    if (!$image) {
                        continue;
                    }

                    $image->sort_order = $sort++;
                    $image->is_primary = ($key === $primaryKey);
                    $image->save();
                } elseif (strpos($key, 'new:') === 0) {
                    $index = (int) substr($key, 4);

                    if (!isset($files[$index])) {
                        continue;
                    }

                    $this->createImage($product, $files[$index], $key === $primaryKey, $sort);
                    $sort++;
                }
            }
        }

        // Guarantee exactly one primary image.
        if (empty($order) && $product->images()->count() === 0) {
            $product->image = null;
            $product->save();

            return;
        }

        if (!$product->images()->where('is_primary', true)->exists()) {
            $first = $product->images()->orderBy('sort_order')->first();

            if ($first) {
                $first->is_primary = true;
                $first->save();
            }
        }

        $primary = $product->images()->reorder()->orderByDesc('is_primary')->orderBy('sort_order')->first();

        $product->image = $primary ? $primary->path : null;
        $product->save();
    }

    private function createImage(Product $product, $file, $isPrimary, $sort)
    {
        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension();
        $path = ProductImageNaming::path($product->sku, $extension);

        $file->storeAs(ProductImageNaming::DIRECTORY, basename($path), 'public');

        return $product->images()->create([
            'path'          => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type'     => $file->getMimeType(),
            'size'          => $file->getSize(),
            'is_primary'    => $isPrimary,
            'sort_order'    => $sort,
        ]);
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
