<?php

namespace App\Http\Requests\products;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class editRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Normalize the SKU before validation so it is always stored in a consistent format.
     */
    protected function prepareForValidation()
    {
        if ($this->has('sku')) {
            $this->merge([
                'sku' => mb_strtoupper(trim((string) $this->input('sku')), 'UTF-8'),
            ]);
        }

        if ($this->has('vendor_sku')) {
            $vendorSku = mb_strtoupper(trim((string) $this->input('vendor_sku')), 'UTF-8');
            $this->merge([
                'vendor_sku' => $vendorSku === '' ? null : $vendorSku,
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $user = auth('user')->user();
        $vendorId = $user->isVendor() ? $user->vendor->id : $this->input('vendor_id');
        $productId = $this->route('id');

        return [
            'sku'           => [
                'required',
                'string',
                'max:100',
                Rule::unique('products', 'sku')
                    ->where('vendor_id', $vendorId)
                    ->ignore($productId),
            ],
            'vendor_sku'    => 'nullable|string|max:100',
            'title'         => 'required|string|max:1000',
            'title_ar'      => 'nullable|string|max:1000',
            'description'   => 'nullable|string',
            'description_ar'=> 'nullable|string',
            'price'         => 'required|numeric|min:0',
            'quantity'      => 'required|integer|min:0',
            'status'        => 'nullable|in:0,1',
            'customer'      => 'nullable|string|max:255',
            'type'          => 'nullable|string|max:100',
            'sale_status'   => 'nullable|in:0,1',
            'variants'      => 'nullable|in:0,1',
            'currency'      => 'nullable|string|max:10',
            'sort_index'    => 'nullable|integer|min:0',
            'vendor_id'     => [
                'nullable',
                'exists:vendors,id',
                Rule::requiredIf(function () {
                    return !auth('user')->user()->isVendor();
                }),
            ],
            'images'        => 'nullable|array',
            'images.*'      => 'image|max:4096',
            'collections'          => 'nullable|array',
            'collections.*'        => 'integer|exists:collections,id',
            'videos'        => 'nullable|array',
            'videos.*'      => 'nullable|array',
            'videos.*.url'  => [
                'nullable',
                'string',
                'max:500',
                function ($attribute, $value, $fail) {
                    if ($value && !\App\Models\ProductVideo::parse($value)) {
                        $fail(trans('admin.Only YouTube and Vimeo links are supported.'));
                    }
                },
            ],
            'videos.*.title' => 'nullable|string|max:255',
            'gallery_order' => 'nullable|array',
            'primary_key'   => 'nullable|string',
            'remove_images' => 'nullable|array',
        ];
    }
}
