<?php

namespace Modules\Weight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWeightRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'title' => ['required_without:weight_unit_id', 'nullable', 'string', 'max:20', \Illuminate\Validation\Rule::unique('weights')->ignore($this->route('weight'))],
            'weight_value' => ['sometimes', 'numeric', 'min:0'],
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
