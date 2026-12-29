<?php

namespace Modules\Cart\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddToCartRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'product_id' => ['required_without:property_id',  'exists:products,id', 'integer', 'min:1'],
            'color_id' => ['nullable',  'exists:colors,id', 'integer', 'min:1'],
            'size_id' => ['nullable',  'exists:sizes,id', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'between:1,1000000'],
            'increment' => ['sometimes', 'boolean'],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }
}
