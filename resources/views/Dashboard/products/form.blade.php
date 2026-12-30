@php
    $translationAr = isset($data) ? $data->translationFor('ar') : null;
    $titleEn = isset($data) ? $data->title : old('title');
    $descriptionEn = isset($data) ? $data->description : old('description');
    $titleAr = old('title_ar', $translationAr ? $translationAr->title : '');
    $descriptionAr = old('description_ar', $translationAr ? $translationAr->description : '');
@endphp

<div class="card-body">
    <div class="row">
        <div class="col-lg-6">
            @include('components.form.input', [
                'class' => 'form-control',
                'attribute' => 'required',
                'name' => 'sku',
                'value' => isset($data) ? $data->sku : old('sku'),
                'label' => trans('admin.SKU'),
            ])
        </div>

        <div class="col-lg-6">
            @include('components.form.input', [
                'class' => 'form-control',
                'name' => 'vendor_sku',
                'value' => old('vendor_sku', isset($data) ? $data->vendor_sku : ''),
                'label' => trans('admin.Vendor SKU'),
            ])
            <small class="form-text text-muted">{{ trans('admin.Leave empty to use the same SKU.') }}</small>
        </div>

        @if ($vendors->count())
            <div class="col-lg-6">
                @include('components.form.select', [
                    'collection' => $vendors,
                    'index' => 'id',
                    'select' => isset($data) ? $data->vendor_id : old('vendor_id'),
                    'name' => 'vendor_id',
                    'label' => trans('admin.Vendor'),
                    'class' => 'form-control select2',
                    'firstDisabled' => true,
                    'attribute' => 'required',
                    'display' => 'name',
                ])
            </div>
        @endif

        <div class="col-lg-6">
            @include('components.form.input', [
                'type' => 'number',
                'class' => 'form-control',
                'attribute' => 'required step=0.01 min=0',
                'name' => 'price',
                'value' => isset($data) ? $data->price : old('price'),
                'label' => trans('admin.Price'),
            ])
        </div>

        <div class="col-lg-6">
            @include('components.form.input', [
                'type' => 'number',
                'class' => 'form-control',
                'attribute' => 'required min=0',
                'name' => 'quantity',
                'value' => isset($data) ? $data->quantity : old('quantity'),
                'label' => trans('admin.Quantity'),
            ])
        </div>

        <div class="col-lg-6">
            <div class="form-group">
                <label>{{ trans('admin.Status') }}</label>
                <select name="status" class="form-control">
                    <option value="1" {{ (int) old('status', $data->status ?? 1) === 1 ? 'selected' : '' }}>{{ trans('admin.Active') }}</option>
                    <option value="0" {{ (int) old('status', $data->status ?? 1) === 0 ? 'selected' : '' }}>{{ trans('admin.Inactive') }}</option>
                </select>
                @error('status')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div class="col-lg-6">
            @include('components.form.input', [
                'class' => 'form-control',
                'name' => 'customer',
                'value' => isset($data) ? $data->customer : old('customer'),
                'label' => trans('admin.Customer'),
            ])
            @error('customer')
                <span class="invalid-feedback d-block">{{ $message }}</span>
            @enderror
        </div>

        <div class="col-lg-6">
            @include('components.form.input', [
                'class' => 'form-control',
                'name' => 'type',
                'value' => isset($data) ? $data->type : old('type'),
                'label' => trans('admin.Type'),
            ])
            @error('type')
                <span class="invalid-feedback d-block">{{ $message }}</span>
            @enderror
        </div>

        <div class="col-lg-6">
            <div class="form-group">
                <label>{{ trans('admin.Currency code') }}</label>
                @php
                    $selectedCurrency = old('currency', $data->currency ?? 'EGP');
                    $currencies = ['EGP', 'USD', 'EUR', 'SAR', 'AED'];
                    if ($selectedCurrency && !in_array($selectedCurrency, $currencies, true)) {
                        $currencies[] = $selectedCurrency;
                    }
                @endphp
                <select name="currency" class="form-control">
                    @foreach ($currencies as $currency)
                        <option value="{{ $currency }}" {{ $selectedCurrency === $currency ? 'selected' : '' }}>{{ $currency }}</option>
                    @endforeach
                </select>
                @error('currency')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div class="col-lg-6">
            <div class="form-group">
                <label>{{ trans('admin.Sale Status') }}</label>
                <select name="sale_status" class="form-control">
                    <option value="0" {{ (int) old('sale_status', $data->sale_status ?? 0) === 0 ? 'selected' : '' }}>{{ trans('admin.Not on sale') }}</option>
                    <option value="1" {{ (int) old('sale_status', $data->sale_status ?? 0) === 1 ? 'selected' : '' }}>{{ trans('admin.On sale') }}</option>
                </select>
                @error('sale_status')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div class="col-lg-6">
            <div class="form-group">
                <label>{{ trans('admin.Variants') }}</label>
                <select name="variants" class="form-control">
                    <option value="0" {{ (int) old('variants', $data->variants ?? 0) === 0 ? 'selected' : '' }}>{{ trans('admin.No variants') }}</option>
                    <option value="1" {{ (int) old('variants', $data->variants ?? 0) === 1 ? 'selected' : '' }}>{{ trans('admin.Has variants') }}</option>
                </select>
                @error('variants')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div class="col-lg-6">
            @include('components.form.input', [
                'type' => 'number',
                'class' => 'form-control',
                'attribute' => 'min=0',
                'name' => 'sort_index',
                'value' => isset($data) ? $data->sort_index : old('sort_index', 0),
                'label' => trans('admin.Sort by Index'),
            ])
            @error('sort_index')
                <span class="invalid-feedback d-block">{{ $message }}</span>
            @enderror
        </div>

        <div class="col-lg-12">
            <div class="form-group">
                <label>{{ trans('admin.Collections') }}</label>
                @php
                    $selectedCollections = array_map('intval', (array) old(
                        'collections',
                        isset($data) ? $data->collections->pluck('id')->all() : []
                    ));
                @endphp
                <select name="collections[]" class="form-control select2" multiple="multiple" style="width: 100%;">
                    @foreach ($taxonomyCategories ?? [] as $taxonomyCategory)
                        @foreach ($taxonomyCategory->parentCollections as $taxonomyParentCollection)
                            @if ($taxonomyParentCollection->collections->count())
                                <optgroup label="{{ $taxonomyCategory->name }} / {{ $taxonomyParentCollection->name }}">
                                    @foreach ($taxonomyParentCollection->collections as $taxonomyCollection)
                                        <option value="{{ $taxonomyCollection->id }}" {{ in_array($taxonomyCollection->id, $selectedCollections, true) ? 'selected' : '' }}>
                                            {{ $taxonomyCollection->name }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    @endforeach
                </select>
                @error('collections')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
                @error('collections.*')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div class="col-lg-12">
            <ul class="nav nav-tabs mt-2" id="product-lang-tabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <a class="nav-link active" id="product-lang-en-tab" data-toggle="tab" href="#product-lang-en"
                        role="tab" aria-controls="product-lang-en" aria-selected="true"
                        data-product-lang-tab data-locale="en">
                        <i class="fas fa-language mr-1"></i> {{ trans('admin.English') }}
                    </a>
                </li>
                <li class="nav-item" role="presentation">
                    <a class="nav-link" id="product-lang-ar-tab" data-toggle="tab" href="#product-lang-ar"
                        role="tab" aria-controls="product-lang-ar" aria-selected="false"
                        data-product-lang-tab data-locale="ar">
                        <i class="fas fa-language mr-1"></i> {{ trans('admin.Arabic') }}
                    </a>
                </li>
            </ul>

            <div class="tab-content border border-top-0 p-3">
                <div class="tab-pane fade show active" id="product-lang-en" role="tabpanel" aria-labelledby="product-lang-en-tab">
                    <div class="row">
                        <div class="col-lg-12">
                            <div class="form-group">
                                <label for="product-title-en">{{ trans('admin.Title') }}</label>
                                <input id="product-title-en" class="form-control" type="text" name="title"
                                    value="{{ $titleEn }}" dir="ltr" required>
                                @error('title')
                                    <span class="invalid-feedback">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>

                        <div class="col-lg-12">
                            <div class="form-group">
                                <label for="product-description-en">{{ trans('admin.Description') }}</label>
                                <textarea id="product-description-en" class="form-control" name="description"
                                    rows="4" dir="ltr">{{ $descriptionEn }}</textarea>
                                @error('description')
                                    <span class="invalid-feedback">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="product-lang-ar" role="tabpanel" aria-labelledby="product-lang-ar-tab">
                    <div class="row">
                        <div class="col-lg-12">
                            <div class="form-group">
                                <label for="product-title-ar">{{ trans('admin.Title') }} ({{ trans('admin.Arabic') }})</label>
                                <input id="product-title-ar" class="form-control" type="text" name="title_ar"
                                    value="{{ $titleAr }}" dir="rtl">
                                @error('title_ar')
                                    <span class="invalid-feedback">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>

                        <div class="col-lg-12">
                            <div class="form-group">
                                <label for="product-description-ar">{{ trans('admin.Description') }} ({{ trans('admin.Arabic') }})</label>
                                <textarea id="product-description-ar" class="form-control" name="description_ar"
                                    rows="4" dir="rtl">{{ $descriptionAr }}</textarea>
                                @error('description_ar')
                                    <span class="invalid-feedback">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>

                        <div class="col-lg-12">
                            <small class="text-muted">{{ trans('admin.Leave the Arabic fields empty to use the English content.') }}</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-12 mt-3">
            <div class="form-group">
                <label>{{ trans('admin.Videos') }}</label>

                @php
                    $videoRows = old('videos', isset($data) ? $data->videos->map(function ($video) {
                        return ['url' => $video->url, 'title' => $video->title];
                    })->all() : []);
                @endphp

                <div id="product-videos">
                    @foreach ($videoRows ?: [['url' => '', 'title' => '']] as $index => $video)
                        <div class="video-row d-flex mb-2">
                            <input type="url" dir="ltr" class="form-control mr-2" name="videos[{{ $index }}][url]"
                                value="{{ $video['url'] ?? '' }}" placeholder="https://www.youtube.com/watch?v=...">
                            <input type="text" class="form-control mr-2" name="videos[{{ $index }}][title]"
                                value="{{ $video['title'] ?? '' }}" placeholder="{{ trans('admin.Title') }}">
                            <button type="button" class="btn btn-danger remove-video" title="{{ trans('admin.Remove') }}">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    @endforeach
                </div>

                <button type="button" id="add-video" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-plus mr-1"></i> {{ trans('admin.Add Video') }}
                </button>
                <small class="form-text text-muted">{{ trans('admin.Only YouTube and Vimeo links are supported.') }}</small>

                @error('videos.*.url')
                    <span class="invalid-feedback d-block">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div class="col-lg-12 mt-3">
            @include('Dashboard.products._image_uploader')
        </div>
    </div>
</div>

<script>
(function () {
    var container = document.getElementById('product-videos');
    var addButton = document.getElementById('add-video');

    if (!container || !addButton) return;

    var nextIndex = container.querySelectorAll('.video-row').length;

    function makeRow(index) {
        var row = document.createElement('div');
        row.className = 'video-row d-flex mb-2';
        row.innerHTML = '<input type="url" dir="ltr" class="form-control mr-2" name="videos[' + index + '][url]" placeholder="https://www.youtube.com/watch?v=...">'
            + '<input type="text" class="form-control mr-2" name="videos[' + index + '][title]" placeholder="@json(trans('admin.Title'))">'
            + '<button type="button" class="btn btn-danger remove-video" title="@json(trans('admin.Remove'))"><i class="fas fa-trash"></i></button>';

        return row;
    }

    addButton.addEventListener('click', function () {
        container.appendChild(makeRow(nextIndex++));
    });

    container.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('.remove-video') : null;

        if (button && button.parentNode) {
            button.parentNode.remove();
        }
    });
})();
</script>
