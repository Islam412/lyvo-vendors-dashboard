<?php

namespace App\Http\Requests\collections;

use Illuminate\Foundation\Http\FormRequest;

class createRequest extends FormRequest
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
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'en.name'     => 'required|string|max:255',
            'ar.name'     => 'required|string|max:255',
            'parent_collection_id' => 'required|integer|exists:parent_collections,id',
            'status'      => 'nullable|in:0,1',
        ];
    }
}
