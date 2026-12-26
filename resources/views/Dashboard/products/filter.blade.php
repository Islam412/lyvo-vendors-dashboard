<section class="content">
    <div class="card collapsed-card">
        <div class="card-header">
            <h3 class="card-title">{{ trans('admin.filter') }}</h3>

            <div class="card-tools">
                <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i>
                </button>
            </div>
            <!-- /.card-tools -->
        </div>
        <!-- /.card-header -->
        <div class="card-body">
            <form method="get" action="{{ route('dashboard.products.index') }}">
                <div class="row">
                    <div class="col-lg-2">
                        @include('components.form.input', [
                            'class' => 'form-control',
                            'name' => 'title',
                            'value' => request('title'),
                            'label' => trans('admin.Title'),
                        ])
                    </div>

                    <div class="col-lg-2">
                        @include('components.form.input', [
                            'class' => 'form-control',
                            'name' => 'sku',
                            'value' => request('sku'),
                            'label' => trans('admin.SKU'),
                        ])
                    </div>

                    @if ($vendors->count())
                        <div class="col-lg-2">
                            @include('components.form.select', [
                                'collection' => $vendors,
                                'index' => 'id',
                                'select' => request('vendor_id'),
                                'name' => 'vendor_id',
                                'label' => trans('admin.Vendor'),
                                'class' => 'form-control',
                                'id' => 'vendor_id',
                                'display' => 'name',
                                'firstDisabled' => false,
                            ])
                        </div>
                    @endif

                    <div class="col-lg-2">
                        @include('components.form.input', [
                            'type' => 'number',
                            'class' => 'form-control',
                            'name' => 'quantity_min',
                            'value' => request('quantity_min'),
                            'label' => trans('admin.Min quantity'),
                        ])
                    </div>

                    <div class="col-lg-2">
                        @include('components.form.input', [
                            'type' => 'number',
                            'class' => 'form-control',
                            'name' => 'quantity_max',
                            'value' => request('quantity_max'),
                            'label' => trans('admin.Max quantity'),
                        ])
                    </div>

                    <div class="col-lg-2">
                        <div class="form-group">
                            <label>{{ trans('admin.Status') }}</label>
                            <select class="form-control" name="status">
                                <option value="">{{ trans('admin.All') }}</option>
                                <option value="1" @selected((string) request('status') === '1')>{{ trans('admin.Active') }}</option>
                                <option value="0" @selected((string) request('status') === '0')>{{ trans('admin.Inactive') }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-lg-2">
                        <div class="form-group">
                            <label>{{ trans('admin.External upload') }}</label>
                            <select class="form-control" name="external_upload">
                                <option value="">{{ trans('admin.All') }}</option>
                                <option value="pending" @selected(request('external_upload') === 'pending')>{{ trans('admin.Pending external upload') }}</option>
                                <option value="create" @selected(request('external_upload') === 'create')>{{ trans('admin.New products to upload') }}</option>
                                <option value="update" @selected(request('external_upload') === 'update')>{{ trans('admin.Edited products to upload') }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-lg-2">
                        <div class="form-group">
                            <label>{{ trans('admin.Image import status') }}</label>
                            <select class="form-control" name="image_import">
                                <option value="">{{ trans('admin.All') }}</option>
                                <option value="pending" @selected(request('image_import') === 'pending')>{{ trans('admin.Pending images') }}</option>
                                <option value="failed" @selected(request('image_import') === 'failed')>{{ trans('admin.Failed images') }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-lg-2">
                        <div class="form-group">
                            <label>{{ trans('admin.Needs attention') }}</label>
                            <select class="form-control" name="missing">
                                <option value="">{{ trans('admin.All') }}</option>
                                <option value="image" @selected(request('missing') === 'image')>{{ trans('admin.Missing image') }}</option>
                                <option value="failed_image" @selected(request('missing') === 'failed_image')>{{ trans('admin.Failed images') }}</option>
                                <option value="translation" @selected(request('missing') === 'translation')>{{ trans('admin.Missing Arabic translation') }}</option>
                                <option value="sku" @selected(request('missing') === 'sku')>{{ trans('admin.Missing SKU') }}</option>
                                <option value="price" @selected(request('missing') === 'price')>{{ trans('admin.Zero price') }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-lg-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary btn-block">
                            <i class="fas fa-search"></i> {{ trans('admin.filter') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
        <!-- /.card-body -->
    </div>
</section>
