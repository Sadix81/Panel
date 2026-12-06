<?php

namespace Modules\Weight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateWeightRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'title' => ['required_without:weight_unit_id', 'nullable', 'string', 'max:20', 'unique:weights'],
            'weight_value' => ['required_without:weight_unit_id', 'nullable', 'numeric', 'min:0'],
            'weight_unit_id' => 'nullable|integer|exists:weight_units,id',
            'unit_amount' => 'required_with:weight_unit_id|nullable|numeric|gt:0|max:100000000|decimal:0,6',
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }
}
