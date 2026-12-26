<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImageImport;
use App\Services\ProductImageImportService;
use Illuminate\Http\Request;

class ProductImageImportController extends Controller
{
    protected $service;

    public function __construct(ProductImageImportService $service)
    {
        $this->service = $service;

        $this->middleware('permissionMiddleware:read-products')->only(['index']);
        $this->middleware('permissionMiddleware:create-products,update-products')->only(['retry', 'retryProduct']);
    }

    public function index(Request $request)
    {
        $user = auth('user')->user();
        $isVendor = $user->isVendor();

        $baseQuery = ProductImageImport::query();

        if ($isVendor) {
            $vendorId = $user->vendor->id;
            $baseQuery->whereHas('product', function ($products) use ($vendorId) {
                $products->where('vendor_id', $vendorId);
            });
        } elseif ($request->filled('vendor_id')) {
            $vendorId = (int) $request->vendor_id;
            $baseQuery->whereHas('product', function ($products) use ($vendorId) {
                $products->where('vendor_id', $vendorId);
            });
        }

        $stats = [
            'total'      => (clone $baseQuery)->count(),
            'pending'    => (clone $baseQuery)->where('status', ProductImageImport::STATUS_PENDING)->count(),
            'processing' => (clone $baseQuery)->where('status', ProductImageImport::STATUS_PROCESSING)->count(),
            'completed'  => (clone $baseQuery)->where('status', ProductImageImport::STATUS_COMPLETED)->count(),
            'failed'     => (clone $baseQuery)->where('status', ProductImageImport::STATUS_FAILED)->count(),
        ];

        $query = clone $baseQuery;
        $query->with(['product.vendor', 'productImport']);

        if ($request->filled('status')) {
            $status = (string) $request->status;

            if (in_array($status, [
                ProductImageImport::STATUS_PENDING,
                ProductImageImport::STATUS_PROCESSING,
                ProductImageImport::STATUS_COMPLETED,
                ProductImageImport::STATUS_FAILED,
            ], true)) {
                $query->where('status', $status);
            }
        }

        if ($request->filled('product_id')) {
            $query->where('product_id', (int) $request->product_id);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);

            if ($search !== '') {
                $like = '%' . $search . '%';

                $query->where(function ($sub) use ($like) {
                    $sub->where('source_url', 'like', $like)
                        ->orWhereHas('product', function ($products) use ($like) {
                            $products->where('title', 'like', $like)
                                ->orWhere('sku', 'like', $like);
                        });
                });
            }
        }

        $hasFilters = $request->filled('status')
            || $request->filled('product_id')
            || $request->filled('search')
            || (!$isVendor && $request->filled('vendor_id'));

        $records = $query->orderByDesc('id')->paginate(25)->withQueryString();

        return view('Dashboard.products.image_imports')->with([
            'records'     => $records,
            'stats'       => $stats,
            'hasFilters'  => $hasFilters,
            'vendors'     => $isVendor ? collect() : \App\Models\Vendor::orderBy('name')->get(),
            'canRetry'    => $user->has_any_permissions(['create-products', 'update-products']),
        ]);
    }

    public function retry(Request $request)
    {
        $user = auth('user')->user();

        $data = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:product_image_imports,id',
        ]);

        $records = ProductImageImport::with('product')
            ->whereIn('id', array_map('intval', (array) $data['ids']))
            ->get();

        foreach ($records as $record) {
            $this->authorizeRecord($record, $user);
        }

        $count = $this->service->retryMany($records);

        if ($request->expectsJson()) {
            return response()->json([
                'status'  => 'success',
                'retried' => $count,
            ]);
        }

        return redirect()->back()->with(
            'success',
            trans('admin.Retried :count image imports.', ['count' => $count])
        );
    }

    public function retryProduct(Request $request, $id)
    {
        $user = auth('user')->user();
        $product = Product::findOrFail($id);

        if ($user->isVendor() && (int) $product->vendor_id !== (int) $user->vendor->id) {
            abort(403);
        }

        $count = $this->service->retryForProduct($product);

        if ($request->expectsJson()) {
            return response()->json([
                'status'  => 'success',
                'retried' => $count,
            ]);
        }

        return redirect()->back()->with(
            'success',
            trans('admin.Retried :count image imports.', ['count' => $count])
        );
    }

    protected function authorizeRecord(ProductImageImport $record, $user): void
    {
        if (!$user->isVendor()) {
            return;
        }

        $product = $record->product;

        if (!$product || (int) $product->vendor_id !== (int) $user->vendor->id) {
            abort(403);
        }
    }
}
