@extends('layouts.admin')

@section('title', trans('admin.Products'))

@section('style')
<style>
    .product-card {
        border: 1px solid #e9ecef;
        border-radius: 12px;
        overflow: hidden;
        background: #fff;
        height: 100%;
        display: flex;
        flex-direction: column;
        transition: transform .18s ease, box-shadow .18s ease;
    }
    .product-card:hover {
        transform: translateY(-6px);
        box-shadow: 0 14px 30px rgba(0, 0, 0, .12);
    }
    .product-card-img {
        position: relative;
        height: 200px;
        background: #f4f6f9;
        overflow: hidden;
    }
    .product-card-img img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
        transition: transform .3s ease;
    }
    .product-card:hover .product-card-img img {
        transform: scale(1.05);
    }
    .product-card-placeholder {
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #b5bcc4;
        font-size: 42px;
    }
    .product-quantity-badge {
        position: absolute;
        top: 10px;
        right: 10px;
        z-index: 2;
    }
    .product-select-wrap {
        position: absolute;
        top: 8px;
        left: 8px;
        z-index: 3;
        background: #fff;
        border-radius: 6px;
        padding: 4px 6px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, .12);
        cursor: pointer;
        margin: 0;
    }
    .product-select-wrap input {
        cursor: pointer;
        margin: 0;
        width: 16px;
        height: 16px;
        vertical-align: middle;
    }

    /* Stats cards */
    .product-stats-row {
        display: flex;
        flex-wrap: wrap;
        gap: 14px;
        margin-bottom: 14px;
    }
    .product-stat-card {
        flex: 1 1 210px;
        background: #fff;
        border: 1px solid #e9ecef;
        border-radius: 12px;
        padding: 14px 18px;
        display: flex;
        align-items: center;
        gap: 12px;
        color: inherit;
        text-decoration: none;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    a.product-stat-card:hover {
        color: inherit;
        text-decoration: none;
        border-color: #cfd6dd;
        box-shadow: 0 6px 16px rgba(0, 0, 0, .06);
    }
    .product-stat-icon {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        flex-shrink: 0;
    }
    .product-stat-icon.stat-all { background: #eef1f5; color: #495057; }
    .product-stat-icon.stat-active { background: #e6f7ee; color: #1e9e5a; }
    .product-stat-icon.stat-draft { background: #e8f4f8; color: #3b7d99; }
    .product-stat-icon.stat-chosen { background: #fdf6e3; color: #c79a2e; }
    .product-stat-icon.stat-pending-create { background: #fff4e5; color: #c77700; }
    .product-stat-icon.stat-pending-update { background: #f3ebff; color: #6f42c1; }
    .product-stat-icon.stat-image-pending { background: #e8f4f8; color: #1d7fb8; }
    .product-stat-icon.stat-image-failed { background: #fef2f2; color: #b91c1c; }
    .product-image-import-badge {
        align-self: flex-start;
        margin-bottom: 8px;
    }
    .product-image-import-badge .fa-spinner {
        font-size: 11px;
    }
    .product-stat-label {
        color: #6c757d;
        font-size: 13px;
        line-height: 1.2;
    }
    .product-stat-value {
        font-size: 22px;
        font-weight: 800;
        line-height: 1.2;
        color: #212529;
    }

    /* Toolbar */
    .product-toolbar {
        background: #fff;
        border: 1px solid #e9ecef;
        border-radius: 12px;
        padding: 10px 12px;
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 14px;
    }
    .product-search-form {
        display: flex;
        align-items: center;
        gap: 10px;
        flex: 1;
        flex-wrap: wrap;
    }
    .product-search-input {
        position: relative;
        flex: 1 1 260px;
    }
    .product-search-input .product-search-btn {
        position: absolute;
        left: 0;
        top: 0;
        bottom: 0;
        width: 40px;
        border: 0;
        background: transparent;
        color: #212529;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        padding: 0;
        z-index: 2;
    }
    .product-search-input input {
        padding-left: 40px;
        border-radius: 10px;
        height: 42px;
    }
    .product-toolbar .btn {
        height: 42px;
        border-radius: 10px;
    }
    .product-view-toggle .btn.active {
        background: #e9ecef;
        color: #212529;
        border-color: #ced4da;
    }

    .product-card-body {
        padding: 14px 16px 16px;
        display: flex;
        flex-direction: column;
        flex: 1;
    }
    .product-vendor-badge {
        align-self: flex-start;
        background: #eef2ff;
        color: #4c5bd4;
        font-weight: 600;
        margin-bottom: 8px;
    }
    .product-upload-badge {
        align-self: flex-start;
        margin-bottom: 8px;
        margin-inline-end: 4px;
    }
    .product-sku-badge {
        align-self: flex-start;
        color: #6c757d;
        font-weight: 600;
        margin-bottom: 8px;
    }
    .product-title {
        font-size: 16px;
        font-weight: 700;
        margin: 0 0 6px;
        min-height: 44px;
    }
    .product-desc {
        color: #6c757d;
        font-size: 13px;
        min-height: 38px;
        margin-bottom: 10px;
    }
    .product-price {
        font-size: 18px;
        font-weight: 800;
        color: #28a745;
    }
    .product-actions .btn {
        margin-left: 4px;
    }
    .product-list-thumb {
        width: 46px;
        height: 46px;
        object-fit: cover;
        border-radius: 8px;
        background: #f4f6f9;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #b5bcc4;
    }
    .product-table-view table {
        margin-bottom: 0;
    }
    .product-table-view th,
    .product-table-view td {
        vertical-align: middle;
    }
    /* Let the price and the action buttons wrap instead of overflowing
       on narrow (mobile) screens. */
    @media (max-width: 575.98px) {
        .product-card .d-flex.justify-content-between {
            flex-wrap: wrap;
            row-gap: .5rem;
        }
        .product-actions {
            justify-content: flex-end;
            margin-top: .5rem;
        }
    }
</style>
@endsection

@section('content')
    <!-- Content Header (Page header) -->
    <div class="content-header">
        <div class="row mb-2">
            <div class="col-sm-6">
            <h1 class="m-0">{{ trans('admin.Products') }}</h1>
            </div><!-- /.col -->
            <div class="col-sm-6">
            <ol class="breadcrumb float-sm-right">
                <li class="breadcrumb-item"><a href="{{route('dashboard.home')}}">{{ trans('admin.Home') }}</a> / {{ trans('admin.Products') }}</li>
            </ol>
            </div><!-- /.col -->
        </div><!-- /.row -->
    </div>
    <!-- /.content-header -->

    <section class="content">
        <div class="product-stats-row">
            <a href="{{ route('dashboard.products.index', request()->except(['status', 'page'])) }}" class="product-stat-card">
                <div class="product-stat-icon stat-all"><i class="fas fa-box"></i></div>
                <div>
                    <div class="product-stat-label">{{ trans('admin.All Products') }}</div>
                    <div class="product-stat-value">{{ $stats['all'] }}</div>
                </div>
            </a>
            <a href="{{ route('dashboard.products.index', array_merge(request()->except(['status', 'page']), ['status' => 1])) }}" class="product-stat-card">
                <div class="product-stat-icon stat-active"><i class="far fa-eye"></i></div>
                <div>
                    <div class="product-stat-label">{{ trans('admin.Active on page') }}</div>
                    <div class="product-stat-value">{{ $stats['active'] }}</div>
                </div>
            </a>
            <a href="{{ route('dashboard.products.index', array_merge(request()->except(['status', 'page']), ['status' => 0])) }}" class="product-stat-card">
                <div class="product-stat-icon stat-draft"><i class="fas fa-list-ul"></i></div>
                <div>
                    <div class="product-stat-label">{{ trans('admin.Draft on page') }}</div>
                    <div class="product-stat-value">{{ $stats['draft'] }}</div>
                </div>
            </a>
            <a href="{{ route('dashboard.products.index', array_merge(request()->except(['status', 'page', 'external_upload']), ['external_upload' => 'create'])) }}" class="product-stat-card">
                <div class="product-stat-icon stat-pending-create"><i class="fas fa-cloud-upload-alt"></i></div>
                <div>
                    <div class="product-stat-label">{{ trans('admin.New products to upload') }}</div>
                    <div class="product-stat-value">{{ $stats['pending_create'] }}</div>
                </div>
            </a>
            <a href="{{ route('dashboard.products.index', array_merge(request()->except(['status', 'page', 'external_upload']), ['external_upload' => 'update'])) }}" class="product-stat-card">
                <div class="product-stat-icon stat-pending-update"><i class="fas fa-edit"></i></div>
                <div>
                    <div class="product-stat-label">{{ trans('admin.Edited products to upload') }}</div>
                    <div class="product-stat-value">{{ $stats['pending_update'] }}</div>
                </div>
            </a>
            <a href="{{ route('dashboard.products.index', array_merge(request()->except(['status', 'page', 'image_import']), ['image_import' => 'pending'])) }}" class="product-stat-card">
                <div class="product-stat-icon stat-image-pending"><i class="fas fa-cloud-arrow-down"></i></div>
                <div>
                    <div class="product-stat-label">{{ trans('admin.Pending image downloads') }}</div>
                    <div class="product-stat-value">{{ $stats['image_import_pending'] }}</div>
                </div>
            </a>
            <a href="{{ route('dashboard.products.index', array_merge(request()->except(['status', 'page', 'image_import']), ['image_import' => 'failed'])) }}" class="product-stat-card">
                <div class="product-stat-icon stat-image-failed"><i class="fas fa-triangle-exclamation"></i></div>
                <div>
                    <div class="product-stat-label">{{ trans('admin.Failed image downloads') }}</div>
                    <div class="product-stat-value">{{ $stats['image_import_failed'] }}</div>
                </div>
            </a>
            <div class="product-stat-card">
                <div class="product-stat-icon stat-chosen"><i class="far fa-check-square"></i></div>
                <div>
                    <div class="product-stat-label">{{ trans('admin.Chosen Products') }}</div>
                    <div class="product-stat-value" id="chosen-products-count">0</div>
                </div>
            </div>
        </div>

        <div class="product-toolbar">
            <form method="get" action="{{ route('dashboard.products.index') }}" class="product-search-form">
                @foreach (request()->except(['title', 'page']) as $key => $value)
                    @if (is_scalar($value))
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <div class="product-search-input">
                    <button type="submit" class="product-search-btn" title="{{ trans('admin.Search...') }}">
                        <i class="fas fa-search"></i>
                    </button>
                    <input type="text" name="title" value="{{ request('title') }}" class="form-control"
                        placeholder="{{ trans('admin.Search...') }}">
                </div>
                <button type="button" id="toggle-products-filter" class="btn btn-outline-secondary">
                    <i class="fas fa-filter"></i> {{ trans('admin.Filters') }}
                </button>
                <div class="btn-group product-view-toggle" role="group">
                    <button type="button" class="btn btn-outline-secondary active" data-product-view="grid"
                        title="{{ trans('admin.Grid view') }}">
                        <i class="fas fa-th-large"></i>
                    </button>
                    <button type="button" class="btn btn-outline-secondary" data-product-view="list"
                        title="{{ trans('admin.List view') }}">
                        <i class="fas fa-list"></i>
                    </button>
                </div>
            </form>
        </div>
    </section>

    <!--start filter-->
    <div id="products-filter-panel">
        @include('Dashboard.products.filter')
    </div>
    <!--end filter-->

    <section class="content">
        <div class="card">
            <div class="card-header">
                @if (auth('user')->user()->has_permission('create-products'))
                    <a href="{{ route('dashboard.products.create') }}" type="button" class="btn btn-info">
                        <i class="fas fa-plus"></i> {{ trans('admin.Add Product') }}
                    </a>
                    <a href="{{ route('dashboard.products.import') }}" type="button" class="btn btn-success">
                        <i class="fas fa-file-import"></i> {{ trans('admin.Import Products') }}
                    </a>
                    @if (auth('user')->user()->has_permission('read-product-imports'))
                        <a href="{{ route('dashboard.products.import.history.index') }}" type="button" class="btn btn-outline-secondary">
                            <i class="fas fa-clock-rotate-left"></i> {{ trans('admin.Import History') }}
                        </a>
                    @endif
                @else
                    <a href="#" type="button" class="btn btn-info disabled">
                        <i class="fas fa-plus"></i> {{ trans('admin.Add Product') }}
                    </a>
                @endif

                @if (auth('user')->user()->has_permission('read-products'))
                    <a href="{{ route('dashboard.products.image-imports.index') }}" type="button" class="btn btn-outline-secondary">
                        <i class="fas fa-cloud-arrow-down"></i> {{ trans('admin.Image imports') }}
                    </a>
                @endif

                @if (auth('user')->user()->has_any_permissions(['create-products', 'update-products']))
                    <a href="{{ route('dashboard.products.images') }}" type="button" class="btn btn-warning">
                        <i class="fas fa-images"></i> {{ trans('admin.Upload product images') }}
                    </a>
                @endif

                @php
                    $externalExportQuery = array_filter(request()->only([
                        'title', 'sku', 'vendor_id', 'quantity_min', 'quantity_max', 'missing', 'external_upload',
                    ]), function ($value) {
                        return $value !== null && $value !== '';
                    });
                @endphp
                <a href="{{ route('dashboard.products.external-upload.export', $externalExportQuery) }}" type="button" class="btn btn-outline-primary">
                    <i class="fas fa-file-export"></i> {{ trans('admin.Export pending products') }}
                </a>
                <button type="button" id="export-selected-products" class="btn btn-outline-primary"
                    data-base-url="{{ route('dashboard.products.external-upload.export') }}" disabled
                    title="{{ trans('admin.Export selected') }}">
                    <i class="fas fa-file-export"></i> {{ trans('admin.Export selected') }}
                </button>
                @if (!auth('user')->user()->isVendor() && auth('user')->user()->has_permission('update-products'))
                    <form method="POST" action="{{ route('dashboard.products.external-upload.complete') }}" id="mark-uploaded-form" class="d-inline">
                        @csrf
                        <span id="mark-uploaded-ids"></span>
                        <button type="submit" class="btn btn-outline-success" id="mark-uploaded-btn" disabled>
                            <i class="fas fa-check"></i> {{ trans('admin.Mark as uploaded') }}
                        </button>
                    </form>
                @endif
            </div>
            <div class="card-body">
                @if ($products->count())
                    <div class="row product-grid-view" id="product-grid-view">
                        @foreach ($products as $product)
                            @php
                                $productTitle = $product->localizedTitle();
                                $productDescription = \App\Support\HtmlSanitizer::plainText($product->localizedDescription());
                            @endphp
                            <div class="col-xl-3 col-lg-4 col-md-6 col-sm-6 mb-4">
                                <div class="product-card">
                                    <div class="product-card-img">
                                        <label class="product-select-wrap" title="{{ trans('admin.Select product') }}">
                                            <input type="checkbox" class="product-select" value="{{ $product->id }}">
                                        </label>
                                        @if ($product->getImageUrl())
                                            <img src="{{ $product->getImageUrl() }}" alt="{{ $productTitle }}">
                                        @else
                                            <div class="product-card-placeholder"><i class="fas fa-image"></i></div>
                                        @endif
                                        <div class="product-quantity-badge">{!! $product->quantityBadge() !!}</div>
                                    </div>
                                    <div class="product-card-body">
                                        <span class="badge product-vendor-badge">{{ $product->vendor ? $product->vendor->name : '' }}</span>
                                        @if ($product->isPendingExternalUpload())
                                            @php
                                                $uploadChangeLabels = $product->externalUploadChangeLabels();
                                            @endphp
                                            <span class="badge {{ $product->isPendingExternalUploadCreate() ? 'badge-warning' : 'badge-info' }} product-upload-badge"
                                                title="{{ trans('admin.Needs external upload') }}@if (count($uploadChangeLabels)): {{ implode(', ', $uploadChangeLabels) }}@endif">
                                                <i class="fas fa-cloud-upload-alt"></i>
                                                {{ $product->isPendingExternalUploadCreate() ? trans('admin.New product') : trans('admin.Edited product') }}
                                            </span>
                                        @endif
                                        @if (($product->failed_image_imports_count ?? 0) > 0)
                                            <span class="badge badge-danger product-image-import-badge"
                                                title="{{ trans('admin.Failed images') }}: {{ $product->failed_image_imports_count }}">
                                                <i class="fas fa-triangle-exclamation"></i>
                                                {{ trans('admin.Failed images') }} ({{ $product->failed_image_imports_count }})
                                            </span>
                                        @elseif (($product->pending_image_imports_count ?? 0) > 0)
                                            <span class="badge badge-info product-image-import-badge"
                                                title="{{ trans('admin.Pending image downloads') }}: {{ $product->pending_image_imports_count }}">
                                                <i class="fas fa-spinner fa-spin"></i>
                                                {{ trans('admin.Pending images') }} ({{ $product->pending_image_imports_count }})
                                            </span>
                                        @endif
                                        @if ($product->sku)
                                            <span class="badge badge-light border product-sku-badge">{{ trans('admin.SKU') }}: {{ $product->sku }}</span>
                                        @endif
                                        @if ($product->vendor_sku && $product->vendor_sku !== $product->sku)
                                            <span class="badge badge-light border product-sku-badge">{{ trans('admin.Vendor SKU') }}: {{ $product->vendor_sku }}</span>
                                        @endif
                                        @if ($product->collections->count())
                                            <span class="badge badge-light border" title="{{ trans('admin.Collections') }}">
                                                <i class="fas fa-layer-group"></i>
                                                {{ $product->collections->first()->getPath() }}
                                                @if ($product->collections->count() > 1)
                                                    +{{ $product->collections->count() - 1 }}
                                                @endif
                                            </span>
                                        @endif
                                        @if (($product->videos_count ?? 0) > 0)
                                            <span class="badge badge-light border" title="{{ trans('admin.Videos') }}">
                                                <i class="fas fa-play-circle"></i> {{ $product->videos_count }}
                                            </span>
                                        @endif
                                        <h5 class="product-title">{{ $productTitle }}</h5>
                                        @if (!$product->isActive())
                                            <div>{!! $product->statusBadge() !!}</div>
                                        @endif
                                        <p class="product-desc">{{ \Illuminate\Support\Str::limit($productDescription, 80) }}</p>
                                        <div class="d-flex justify-content-between align-items-center mt-auto">
                                            <span class="product-price">{{ number_format($product->price, 2) }}</span>
                                            <div class="product-actions">
                                                <a class="btn btn-sm btn-info" href="{{ route('dashboard.products.show', $product->id) }}" title="{{ trans('admin.Show') }}">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                @if (auth('user')->user()->has_permission('update-products'))
                                                    <a class="btn btn-sm btn-primary" href="{{ route('dashboard.products.edit', $product->id) }}" title="{{ trans('admin.Edit') }}">
                                                        <i class="fas fa-pen"></i>
                                                    </a>
                                                @endif
                                                @if (($product->failed_image_imports_count ?? 0) > 0 && auth('user')->user()->has_any_permissions(['create-products', 'update-products']))
                                                    <form method="POST" action="{{ route('dashboard.products.image-imports.retry-product', $product->id) }}" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-warning" title="{{ trans('admin.Retry failed images') }}">
                                                            <i class="fas fa-rotate-right"></i>
                                                        </button>
                                                    </form>
                                                @endif
                                                @if (auth('user')->user()->has_permission('delete-products'))
                                                    <a class="btn btn-sm btn-danger delete-popup" href="#" data-toggle="modal" data-target="#modal-default"
                                                        data-url="{{ route('dashboard.products.destroy', $product->id) }}" title="{{ trans('admin.Delete') }}">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="product-table-view" id="product-table-view" style="display: none;">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th style="width: 36px;">
                                            <input type="checkbox" id="select-all-products" title="{{ trans('admin.Select all') }}">
                                        </th>
                                        <th>{{ trans('admin.Images') }}</th>
                                        <th>{{ trans('admin.Title') }}</th>
                                        <th>{{ trans('admin.Vendor') }}</th>
                                        <th>{{ trans('admin.SKU') }}</th>
                                        <th>{{ trans('admin.Price') }}</th>
                                        <th>{{ trans('admin.Quantity') }}</th>
                                        <th>{{ trans('admin.Status') }}</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($products as $product)
                                        @php
                                            $productTitle = $product->localizedTitle();
                                        @endphp
                                        <tr>
                                            <td>
                                                <input type="checkbox" class="product-select" value="{{ $product->id }}">
                                            </td>
                                            <td>
                                                @if ($product->getImageUrl())
                                                    <img src="{{ $product->getImageUrl() }}" alt="{{ $productTitle }}" class="product-list-thumb">
                                                @else
                                                    <span class="product-list-thumb"><i class="fas fa-image"></i></span>
                                                @endif
                                            </td>
                                            <td>
                                                <strong>{{ $productTitle }}</strong>
                                                @if ($product->isPendingExternalUpload())
                                                    @php
                                                        $uploadChangeLabels = $product->externalUploadChangeLabels();
                                                    @endphp
                                                    <div class="mt-1">
                                                        <span class="badge {{ $product->isPendingExternalUploadCreate() ? 'badge-warning' : 'badge-info' }}"
                                                            title="{{ trans('admin.Needs external upload') }}@if (count($uploadChangeLabels)): {{ implode(', ', $uploadChangeLabels) }}@endif">
                                                            <i class="fas fa-cloud-upload-alt"></i>
                                                            {{ $product->isPendingExternalUploadCreate() ? trans('admin.New product') : trans('admin.Edited product') }}
                                                        </span>
                                                    </div>
                                                @endif
                                                @if (($product->failed_image_imports_count ?? 0) > 0)
                                                    <div class="mt-1">
                                                        <span class="badge badge-danger" title="{{ trans('admin.Failed images') }}: {{ $product->failed_image_imports_count }}">
                                                            <i class="fas fa-triangle-exclamation"></i>
                                                            {{ trans('admin.Failed images') }} ({{ $product->failed_image_imports_count }})
                                                        </span>
                                                    </div>
                                                @elseif (($product->pending_image_imports_count ?? 0) > 0)
                                                    <div class="mt-1">
                                                        <span class="badge badge-info" title="{{ trans('admin.Pending image downloads') }}: {{ $product->pending_image_imports_count }}">
                                                            <i class="fas fa-spinner fa-spin"></i>
                                                            {{ trans('admin.Pending images') }} ({{ $product->pending_image_imports_count }})
                                                        </span>
                                                    </div>
                                                @endif
                                            </td>
                                            <td>{{ $product->vendor ? $product->vendor->name : '' }}</td>
                                            <td>
                                                {{ $product->sku }}
                                                @if ($product->vendor_sku && $product->vendor_sku !== $product->sku)
                                                    <div class="small text-muted">{{ trans('admin.Vendor SKU') }}: {{ $product->vendor_sku }}</div>
                                                @endif
                                            </td>
                                            <td>{{ number_format($product->price, 2) }}</td>
                                            <td>{!! $product->quantityBadge() !!}</td>
                                            <td>{!! $product->statusBadge() !!}</td>
                                            <td class="text-right text-nowrap">
                                                <a class="btn btn-sm btn-info" href="{{ route('dashboard.products.show', $product->id) }}" title="{{ trans('admin.Show') }}">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                @if (auth('user')->user()->has_permission('update-products'))
                                                    <a class="btn btn-sm btn-primary" href="{{ route('dashboard.products.edit', $product->id) }}" title="{{ trans('admin.Edit') }}">
                                                        <i class="fas fa-pen"></i>
                                                    </a>
                                                @endif
                                                @if (($product->failed_image_imports_count ?? 0) > 0 && auth('user')->user()->has_any_permissions(['create-products', 'update-products']))
                                                    <form method="POST" action="{{ route('dashboard.products.image-imports.retry-product', $product->id) }}" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-warning" title="{{ trans('admin.Retry failed images') }}">
                                                            <i class="fas fa-rotate-right"></i>
                                                        </button>
                                                    </form>
                                                @endif
                                                @if (auth('user')->user()->has_permission('delete-products'))
                                                    <a class="btn btn-sm btn-danger delete-popup" href="#" data-toggle="modal" data-target="#modal-default"
                                                        data-url="{{ route('dashboard.products.destroy', $product->id) }}" title="{{ trans('admin.Delete') }}">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="d-flex justify-content-center">
                        {{ $products->links() }}
                    </div>
                @else
                    <div class="text-center py-5">
                        <i class="fas fa-box-open" style="font-size: 54px; color: #b5bcc4;"></i>
                        <h4 class="mt-3 text-muted">{{ trans('admin.No products found') }}</h4>
                    </div>
                @endif
            </div>
        </div>
    </section>
@endsection

@section('script')
<script>
(function () {
    var chosenCount = document.getElementById('chosen-products-count');
    var gridView = document.getElementById('product-grid-view');
    var tableView = document.getElementById('product-table-view');
    var selectAll = document.getElementById('select-all-products');
    var exportSelected = document.getElementById('export-selected-products');
    var markUploadedForm = document.getElementById('mark-uploaded-form');
    var markUploadedBtn = document.getElementById('mark-uploaded-btn');
    var markUploadedIds = document.getElementById('mark-uploaded-ids');

    function selectedIds() {
        var seen = {};
        return Array.prototype.map.call(
            document.querySelectorAll('.product-select:checked'),
            function (checkbox) { return checkbox.value; }
        ).filter(function (id) {
            if (seen[id]) return false;
            seen[id] = true;
            return true;
        });
    }

    function updateChosenCount() {
        var ids = selectedIds();

        if (chosenCount) {
            chosenCount.textContent = ids.length;
        }

        if (exportSelected) {
            exportSelected.disabled = ids.length === 0;
        }

        if (markUploadedBtn) {
            markUploadedBtn.disabled = ids.length === 0;
        }
    }

    document.addEventListener('change', function (event) {
        if (event.target.classList && event.target.classList.contains('product-select')) {
            updateChosenCount();
            if (selectAll) {
                selectAll.checked = document.querySelectorAll('.product-select').length > 0
                    && document.querySelectorAll('.product-select:checked').length === document.querySelectorAll('.product-select').length;
            }
        }
    });

    if (exportSelected) {
        exportSelected.addEventListener('click', function () {
            var ids = selectedIds();

            if (!ids.length) return;

            var baseUrl = exportSelected.getAttribute('data-base-url');
            var separator = baseUrl.indexOf('?') === -1 ? '?' : '&';
            window.location.href = baseUrl + separator + 'ids=' + encodeURIComponent(ids.join(','));
        });
    }

    if (markUploadedForm && markUploadedIds) {
        markUploadedForm.addEventListener('submit', function (event) {
            var ids = selectedIds();

            if (!ids.length) {
                event.preventDefault();
                return;
            }

            markUploadedIds.innerHTML = '';

            ids.forEach(function (id) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = id;
                markUploadedIds.appendChild(input);
            });
        });
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            Array.prototype.forEach.call(document.querySelectorAll('.product-select'), function (checkbox) {
                checkbox.checked = selectAll.checked;
            });
            updateChosenCount();
        });
    }

    var filterButton = document.getElementById('toggle-products-filter');
    var filterPanel = document.querySelector('#products-filter-panel .card');

    if (filterButton && filterPanel) {
        filterButton.addEventListener('click', function () {
            filterPanel.classList.toggle('collapsed-card');
            filterButton.classList.toggle('active');
        });
    }

    var viewButtons = document.querySelectorAll('[data-product-view]');

    function applyView(view) {
        if (!gridView || !tableView) return;
        gridView.style.display = view === 'list' ? 'none' : '';
        tableView.style.display = view === 'list' ? '' : 'none';
        Array.prototype.forEach.call(viewButtons, function (button) {
            button.classList.toggle('active', button.getAttribute('data-product-view') === view);
        });
    }

    Array.prototype.forEach.call(viewButtons, function (button) {
        button.addEventListener('click', function () {
            applyView(button.getAttribute('data-product-view'));
        });
    });

    updateChosenCount();
})();
</script>
@endsection
