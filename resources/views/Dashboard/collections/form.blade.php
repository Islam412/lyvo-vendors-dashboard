<div class="card-body">
    <div class="row">
        @foreach(LaravelLocalization::getSupportedLocales() as $localeCode => $properties)
            <div class="col-lg-6">
                @include('components.form.input', [
                    'type' => 'text',
                    'class' => 'form-control',
                    'attribute' => 'required',
                    'name' => "{$localeCode}[name]",
                    'value' => old("{$localeCode}.name", isset($data) ? optional($data->translate($localeCode))->name : ''),
                    'label' => trans('admin.name') . " ({$properties['native']})",
                ])
            </div>
        @endforeach

        <div class="col-lg-6">
            <div class="form-group">
                <label>{{ trans('admin.Parent Collection') }}</label>
                <select name="parent_collection_id" class="form-control select2" required style="width: 100%;">
                    <option value="">{{ trans('admin.Select') }}</option>
                    @foreach ($categories as $category)
                        <optgroup label="{{ optional($category->translate(LaravelLocalization::getCurrentLocale()))->name ?? $category->name }}">
                            @foreach ($category->parentCollections as $parentCollection)
                                <option value="{{ $parentCollection->id }}" {{ (int) old('parent_collection_id', $data->parent_collection_id ?? 0) === $parentCollection->id ? 'selected' : '' }}>
                                    {{ optional($parentCollection->translate(LaravelLocalization::getCurrentLocale()))->name ?? $parentCollection->name }}
                                </option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                @error('parent_collection_id')
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>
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
            <div class="form-group">
                <label>{{ trans('admin.External ID') }}</label>
                <input type="text" class="form-control" value="{{ isset($data) ? $data->external_id : '' }}" readonly>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="form-group">
                <label>{{ trans('admin.External NUID') }}</label>
                <input type="text" class="form-control" value="{{ isset($data) ? $data->external_nuid : '' }}" readonly>
            </div>
        </div>
    </div>
</div>
