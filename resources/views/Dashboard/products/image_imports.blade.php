@extends('layouts.admin')

@section('title', trans('admin.Image imports'))

@section('style')
<style>
    .ii-page {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }
    .ii-stats-row {
        display: flex;
        flex-wrap: wrap;
        gap: 14px;
    }
    .ii-stat-card {
        flex: 1 1 170px;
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
    a.ii-stat-card:hover {
        color: inherit;
        text-decoration: none;
        border-color: #cfd6dd;
        box-shadow: 0 6px 16px rgba(0, 0, 0, .06);
    }
    .ii-stat-card.is-active {
        border-color: var(--color-primary);
        box-shadow: 0 0 0 3px var(--color-primary-light);
    }
    .ii-stat-icon {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 17px;
        flex-shrink: 0;
    }
    .ii-stat-icon.stat-all { background: #eef1f5; color: #495057; }
    .ii-stat-icon.stat-pending { background: #eef4ff; color: #1d4ed8; }
    .ii-stat-icon.stat-processing { background: #e8f4f8; color: #0e7490; }
    .ii-stat-icon.stat-completed { background: #ecfdf5; color: #047857; }
    .ii-stat-icon.stat-failed { background: #fef2f2; color: #b91c1c; }
    .ii-stat-label {
        color: #6c757d;
        font-size: 13px;
        line-height: 1.2;
    }
    .ii-stat-value {
        font-size: 22px;
        font-weight: 800;
        line-height: 1.2;
        color: #212529;
    }
    .ii-card {
        border: 1px solid #e9ecef;
        border-radius: 12px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, .03);
    }
    .ii-card .card-header {
        background: #fff;
        border-bottom: 1px solid #f0f2f5;
        border-radius: 12px 12px 0 0;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }
    .ii-card-title {
        font-weight: 700;
        color: #212529;
        display: flex;
        align-items: center;
        gap: 8px;
        margin-inline-end: auto;
    }
    .ii-filters-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
        gap: 12px;
        align-items: end;
    }
    .ii-filters-grid label {
        font-size: 13px;
        font-weight: 600;
        color: #495057;
        margin-bottom: 5px;
    }
    .ii-table {
        margin-bottom: 0;
    }
    .ii-table th {
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: .03em;
        color: #6c757d;
        border-top: 0;
        white-space: nowrap;
    }
    .ii-table td {
        vertical-align: middle;
        font-size: 13px;
    }
    .ii-url {
        max-width: 320px;
        overflow-wrap: anywhere;
        color: #495057;
    }
    .ii-error {
        color: #b91c1c;
        max-width: 280px;
        overflow-wrap: anywhere;
    }
    .ii-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: .25rem .55rem;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
    }
    .ii-badge-success { background: #ecfdf5; color: #047857; }
    .ii-badge-info { background: #eff6ff; color: #1d4ed8; }
    .ii-badge-muted { background: #f1f3f6; color: #495057; }
    .ii-badge-danger { background: #fef2f2; color: #b91c1c; }
    .ii-empty {
        text-align: center;
        padding: 48px 16px;
        color: #6c757d;
    }
    .ii-empty i {
        font-size: 48px;
        color: #c7ced6;
        margin-bottom: 12px;
    }
</style>
@endsection

@section('content')
    <div class="content-header">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h1 class="m-0">{{ trans('admin.Image imports') }}</h1>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard.home') }}">{{ trans('admin.Home') }}</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('dashboard.products.index') }}">{{ trans('admin.Products') }}</a></li>
                    <li class="breadcrumb-item active">{{ trans('admin.Image imports') }}</li>
                </ol>
            </div>
        </div>
    </div>

    <section class="content">
        <div class="ii-page">
            @if (session('success'))
                <div class="alert alert-success mb-0">
                    <i class="fas fa-circle-check"></i> {{ session('success') }}
                </div>
            @endif

            <p class="text-muted mb-0">
                {{ trans('admin.Image imports hint') }}
            </p>

            <div class="ii-stats-row">
                <a href="{{ route('dashboard.products.image-imports.index') }}"
                   class="ii-stat-card {{ !$hasFilters ? 'is-active' : '' }}">
                    <div class="ii-stat-icon stat-all"><i class="fas fa-images"></i></div>
                    <div>
                        <div class="ii-stat-label">{{ trans('admin.Total') }}</div>
                        <div class="ii-stat-value">{{ $stats['total'] }}</div>
                    </div>
                </a>
                <a href="{{ route('dashboard.products.image-imports.index', ['status' => 'pending']) }}"
                   class="ii-stat-card {{ request('status') === 'pending' ? 'is-active' : '' }}">
                    <div class="ii-stat-icon stat-pending"><i class="fas fa-clock"></i></div>
                    <div>
                        <div class="ii-stat-label">{{ trans('admin.Pending') }}</div>
                        <div class="ii-stat-value">{{ $stats['pending'] }}</div>
                    </div>
                </a>
                <a href="{{ route('dashboard.products.image-imports.index', ['status' => 'processing']) }}"
                   class="ii-stat-card {{ request('status') === 'processing' ? 'is-active' : '' }}">
                    <div class="ii-stat-icon stat-processing"><i class="fas fa-spinner"></i></div>
                    <div>
                        <div class="ii-stat-label">{{ trans('admin.Processing') }}</div>
                        <div class="ii-stat-value">{{ $stats['processing'] }}</div>
                    </div>
                </a>
                <a href="{{ route('dashboard.products.image-imports.index', ['status' => 'completed']) }}"
                   class="ii-stat-card {{ request('status') === 'completed' ? 'is-active' : '' }}">
                    <div class="ii-stat-icon stat-completed"><i class="fas fa-circle-check"></i></div>
                    <div>
                        <div class="ii-stat-label">{{ trans('admin.Completed') }}</div>
                        <div class="ii-stat-value">{{ $stats['completed'] }}</div>
                    </div>
                </a>
                <a href="{{ route('dashboard.products.image-imports.index', ['status' => 'failed']) }}"
                   class="ii-stat-card {{ request('status') === 'failed' ? 'is-active' : '' }}">
                    <div class="ii-stat-icon stat-failed"><i class="fas fa-triangle-exclamation"></i></div>
                    <div>
                        <div class="ii-stat-label">{{ trans('admin.Failed') }}</div>
                        <div class="ii-stat-value">{{ $stats['failed'] }}</div>
                    </div>
                </a>
            </div>

            <div class="card ii-card">
                <div class="card-header">
                    <div class="ii-card-title">
                        <i class="fas fa-sliders"></i> {{ trans('admin.Filters') }}
                    </div>
                    @if ($hasFilters)
                        <a href="{{ route('dashboard.products.image-imports.index') }}" class="btn btn-sm btn-default">
                            <i class="fas fa-xmark"></i> {{ trans('admin.Clear filters') }}
                        </a>
                    @endif
                </div>
                <div class="card-body">
                    <form method="get" action="{{ route('dashboard.products.image-imports.index') }}">
                        <div class="ii-filters-grid">
                            <div>
                                <label for="ii-search">{{ trans('admin.Search') }}</label>
                                <input type="text" id="ii-search" name="search" value="{{ request('search') }}"
                                       class="form-control" placeholder="{{ trans('admin.Search by product or URL...') }}">
                            </div>
                            <div>
                                <label for="ii-status">{{ trans('admin.Status') }}</label>
                                <select name="status" id="ii-status" class="form-control">
                                    <option value="">{{ trans('admin.All') }}</option>
                                    @foreach (['pending', 'processing', 'completed', 'failed'] as $status)
                                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ trans('admin.' . ucfirst($status)) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @if ($vendors->count())
                                <div>
                                    <label for="ii-vendor">{{ trans('admin.Vendor') }}</label>
                                    <select name="vendor_id" id="ii-vendor" class="form-control">
                                        <option value="">{{ trans('admin.All') }}</option>
                                        @foreach ($vendors as $vendor)
                                            <option value="{{ $vendor->id }}" @selected((string) request('vendor_id') === (string) $vendor->id)>{{ $vendor->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            @if (request('product_id'))
                                <input type="hidden" name="product_id" value="{{ request('product_id') }}">
                            @endif
                            <div>
                                <button type="submit" class="btn btn-primary btn-block">
                                    <i class="fas fa-search"></i> {{ trans('admin.filter') }}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card ii-card">
                <div class="card-header">
                    <div class="ii-card-title">
                        <i class="fas fa-list"></i> {{ trans('admin.Image imports') }}
                        <span class="text-muted small">({{ $records->total() }})</span>
                    </div>
                    @if ($canRetry)
                        <form id="ii-bulk-form" method="POST" action="{{ route('dashboard.products.image-imports.retry') }}">
                            @csrf
                            <button type="submit" id="ii-bulk-retry" class="btn btn-sm btn-warning" disabled>
                                <i class="fas fa-rotate-right"></i> {{ trans('admin.Retry selected') }}
                            </button>
                        </form>
                    @endif
                </div>
                <div class="card-body p-0">
                    @if ($records->count())
                        <div class="table-responsive">
                            <table class="table table-hover ii-table">
                                <thead>
                                    <tr>
                                        @if ($canRetry)
                                            <th style="width: 36px;">
                                                <input type="checkbox" id="ii-select-all" title="{{ trans('admin.Select all') }}">
                                            </th>
                                        @endif
                                        <th>{{ trans('admin.Product') }}</th>
                                        <th>{{ trans('admin.Image') }}</th>
                                        <th>{{ trans('admin.Status') }}</th>
                                        <th>{{ trans('admin.Attempts') }}</th>
                                        <th>{{ trans('admin.Next retry') }}</th>
                                        <th>{{ trans('admin.Last error') }}</th>
                                        <th>{{ trans('admin.Updated') }}</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($records as $record)
                                        @php
                                            $product = $record->product;
                                            $statusClass = $record->isCompleted()
                                                ? 'ii-badge-success'
                                                : ($record->isFailed()
                                                    ? 'ii-badge-danger'
                                                    : ($record->isProcessing() ? 'ii-badge-info' : 'ii-badge-muted'));
                                        @endphp
                                        <tr>
                                            @if ($canRetry)
                                                <td>
                                                    @if ($record->isFailed())
                                                        <input type="checkbox" name="ids[]" value="{{ $record->id }}"
                                                               form="ii-bulk-form" class="ii-row-checkbox">
                                                    @endif
                                                </td>
                                            @endif
                                            <td>
                                                @if ($product)
                                                    <a href="{{ route('dashboard.products.show', $product->id) }}" class="font-weight-bold">
                                                        {{ $product->localizedTitle() }}
                                                    </a>
                                                    <div class="small text-muted">
                                                        @if ($product->sku)
                                                            <span dir="ltr">{{ $product->sku }}</span>
                                                        @endif
                                                        @if ($product->vendor)
                                                            &middot; {{ $product->vendor->name }}
                                                        @endif
                                                    </div>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td>
                                                <div class="d-flex flex-column">
                                                    <span class="ii-badge ii-badge-muted mb-1">
                                                        @if ((int) $record->position === 0)
                                                            <i class="fas fa-star"></i> {{ trans('admin.Main Image') }}
                                                        @else
                                                            #{{ (int) $record->position + 1 }}
                                                        @endif
                                                    </span>
                                                    <span class="ii-url small" dir="ltr">{{ \Illuminate\Support\Str::limit($record->source_url, 70) }}</span>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="ii-badge {{ $statusClass }}">
                                                    @if ($record->isProcessing())
                                                        <i class="fas fa-spinner fa-spin"></i>
                                                    @elseif ($record->isFailed())
                                                        <i class="fas fa-triangle-exclamation"></i>
                                                    @elseif ($record->isCompleted())
                                                        <i class="fas fa-check"></i>
                                                    @else
                                                        <i class="fas fa-clock"></i>
                                                    @endif
                                                    {{ $record->statusLabel() }}
                                                </span>
                                            </td>
                                            <td>
                                                {{ (int) $record->attempts }} / {{ \App\Models\ProductImageImport::MAX_ATTEMPTS }}
                                            </td>
                                            <td>
                                                @if ($record->isPending())
                                                    @if ($record->next_retry_at)
                                                        {{ $record->next_retry_at->format('Y-m-d H:i') }}
                                                    @else
                                                        <span class="text-muted">{{ trans('admin.Queued') }}</span>
                                                    @endif
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($record->last_error)
                                                    <span class="ii-error small" title="{{ $record->last_error }}">
                                                        {{ \Illuminate\Support\Str::limit($record->last_error, 70) }}
                                                    </span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td class="text-nowrap">{{ $record->updated_at ? $record->updated_at->format('Y-m-d H:i') : '' }}</td>
                                            <td class="text-nowrap text-right">
                                                @if ($record->isFailed() && $canRetry)
                                                    <form method="POST" action="{{ route('dashboard.products.image-imports.retry') }}" class="d-inline">
                                                        @csrf
                                                        <input type="hidden" name="ids[]" value="{{ $record->id }}">
                                                        <button type="submit" class="btn btn-sm btn-warning" title="{{ trans('admin.Retry image') }}">
                                                            <i class="fas fa-rotate-right"></i> {{ trans('admin.Retry') }}
                                                        </button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="d-flex justify-content-center p-3">
                            {{ $records->links() }}
                        </div>
                    @else
                        <div class="ii-empty">
                            <i class="fas fa-images"></i>
                            <h5 class="mb-1">{{ trans('admin.No image imports found') }}</h5>
                            <p class="mb-0">{{ trans('admin.No image imports found hint') }}</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection

@section('script')
<script>
(function () {
    var form = document.getElementById('ii-bulk-form');
    var button = document.getElementById('ii-bulk-retry');
    var selectAll = document.getElementById('ii-select-all');
    var checkboxes = document.querySelectorAll('.ii-row-checkbox');

    function selected() {
        return document.querySelectorAll('.ii-row-checkbox:checked');
    }

    function update() {
        if (button) {
            button.disabled = selected().length === 0;
        }

        if (selectAll) {
            selectAll.checked = checkboxes.length > 0 && selected().length === checkboxes.length;
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            Array.prototype.forEach.call(checkboxes, function (checkbox) {
                checkbox.checked = selectAll.checked;
            });
            update();
        });
    }

    Array.prototype.forEach.call(checkboxes, function (checkbox) {
        checkbox.addEventListener('change', update);
    });

    if (form) {
        form.addEventListener('submit', function (event) {
            if (selected().length === 0) {
                event.preventDefault();
            }
        });
    }

    update();
})();
</script>
@endsection
