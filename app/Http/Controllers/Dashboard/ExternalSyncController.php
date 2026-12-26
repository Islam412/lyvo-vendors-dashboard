<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessProductImportChunk;
use App\Models\ProductImport;
use App\Models\ProductImportItem;
use App\Services\ProductImportService;
use App\Services\TaxonomyImportService;
use App\Services\VendorImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExternalSyncController extends Controller
{
    protected $VendorImportService;
    protected $ProductImportService;
    protected $TaxonomyImportService;

    public function __construct(
        VendorImportService $VendorImportService,
        ProductImportService $ProductImportService,
        TaxonomyImportService $TaxonomyImportService
    ) {
        $this->VendorImportService = $VendorImportService;
        $this->ProductImportService = $ProductImportService;
        $this->TaxonomyImportService = $TaxonomyImportService;

        $this->middleware('permissionMiddleware:create-products')->only(['index', 'productsStart']);
        $this->middleware('permissionMiddleware:create-vendors')->only(['vendorPreview', 'vendorImport']);
        $this->middleware('permissionMiddleware:create-categories')->only(['categoryImport']);
        $this->middleware('permissionMiddleware:create-parent-collections')->only(['parentCollectionImport']);
        $this->middleware('permissionMiddleware:create-collections')->only(['collectionImport']);
    }

    /**
     * External system sync page (vendors + products from lyvoeg.com exports).
     */
    public function index()
    {
        $user = $this->guardAdmin();

        return view('Dashboard.sync.index')->with([
            'canSyncVendors' => $user->has_permission('create-vendors'),
            'canSyncCategories' => $user->has_permission('create-categories'),
            'canSyncParentCollections' => $user->has_permission('create-parent-collections'),
            'canSyncCollections' => $user->has_permission('create-collections'),
        ]);
    }

    public function vendorPreview(Request $request)
    {
        $user = $this->guardAdmin();

        $request->validate([
            'rows' => 'required|array|min:1|max:' . VendorImportService::MAX_ROWS,
        ]);

        $rows = (array) $request->input('rows', []);

        if ($invalid = $this->invalidVendorRows($rows)) {
            return $invalid;
        }

        $result = $this->VendorImportService->preview($rows, $user);

        return response()->json(array_merge(['status' => 'success'], $result));
    }

    public function vendorImport(Request $request)
    {
        $user = $this->guardAdmin();

        $request->validate([
            'rows' => 'required|array|min:1|max:' . VendorImportService::MAX_ROWS,
        ]);

        $rows = (array) $request->input('rows', []);

        // Stop the whole operation before writing anything when any row has an invalid email.
        if ($invalid = $this->invalidVendorRows($rows)) {
            return $invalid;
        }

        $result = $this->VendorImportService->import($rows, $user);

        return response()->json(array_merge(['status' => 'success'], $result));
    }

    /**
     * Import categories sheet (category.xlsx).
     */
    public function categoryImport(Request $request)
    {
        $this->guardAdmin();

        $rows = $this->validatedTaxonomyRows($request);

        return response()->json(array_merge(
            ['status' => 'success'],
            $this->TaxonomyImportService->importCategories($rows)
        ));
    }

    /**
     * Import parentcollection sheet (parentcollection.xlsx) into parent collections.
     */
    public function parentCollectionImport(Request $request)
    {
        $this->guardAdmin();

        $rows = $this->validatedTaxonomyRows($request);

        return response()->json(array_merge(
            ['status' => 'success'],
            $this->TaxonomyImportService->importParentCollections($rows)
        ));
    }

    /**
     * Import collection sheet (collection.xlsx) into collections.
     */
    public function collectionImport(Request $request)
    {
        $this->guardAdmin();

        $rows = $this->validatedTaxonomyRows($request);

        return response()->json(array_merge(
            ['status' => 'success'],
            $this->TaxonomyImportService->importCollections($rows)
        ));
    }

    private function validatedTaxonomyRows(Request $request)
    {
        $request->validate([
            'rows' => 'required|array|min:1|max:' . TaxonomyImportService::MAX_ROWS,
        ]);

        return array_values((array) $request->input('rows', []));
    }

    /**
     * Return a 422 validation response when the external vendors sheet has
     * invalid or missing emails; otherwise null.
     */
    private function invalidVendorRows(array $rows)
    {
        $errors = $this->VendorImportService->validateExternalRows($rows);

        if (!$errors) {
            return null;
        }

        return response()->json([
            'message' => trans('admin.Vendor sync stopped: fix the invalid emails and try again.'),
            'errors'  => $errors,
        ], 422);
    }

    /**
     * Start the queued external products sync. Every row carries its own
     * vendorproviderid, so the import itself is not bound to a single vendor.
     */
    public function productsStart(Request $request)
    {
        $user = $this->guardAdmin();

        $request->validate([
            'rows'      => 'required|array|min:1|max:' . ProductImportService::MAX_ROWS,
            'file_name' => 'nullable|string|max:255',
        ]);

        $rows = array_values((array) $request->input('rows', []));
        $fileName = trim((string) $request->input('file_name', ''));

        // Preflight validation: abort the whole sync before queuing anything.
        $errors = $this->ProductImportService->validateExternalRows($rows);

        if ($errors) {
            return response()->json([
                'message' => trans('admin.Product sync stopped: fix the errors below and try again.'),
                'errors'  => $errors,
            ], 422);
        }

        $import = DB::transaction(function () use ($rows, $user, $fileName) {
            $import = ProductImport::create([
                'vendor_id'  => null,
                'mode'       => ProductImport::MODE_EXTERNAL,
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
     * External sync is a dashboard-admin tool; vendor accounts must not run it.
     */
    private function guardAdmin()
    {
        $user = auth('user')->user();

        if (!$user || $user->isVendor()) {
            abort(403);
        }

        return $user;
    }
}
