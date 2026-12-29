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
        if ($this->has('unit_name') || $this->filled('weight_unit_id') || $this->has('unit_amount')) {
            return [
                'weight_unit_id' => $this->has('unit_name') ? 'prohibited' : 'required|integer|exists:weight_units,id',
                'unit_name' => 'sometimes|required|string|max:40',
                'unit_amount' => 'bail|required|numeric|gt:0|max:100000000|decimal:0,6',
            ];
        }

        return $this->legacyRules();
    }

    public function messages(): array
    {
        return [
            'unit_amount.numeric' => 'مقدار وزن باید عدد باشد.',
            'unit_amount.gt' => 'مقدار وزن باید بیشتر از صفر باشد.',
            'unit_amount.decimal' => 'مقدار وزن می‌تواند حداکثر شش رقم اعشار داشته باشد.',
            'weight_unit_id.prohibited' => 'فقط نام واحد جدید یا یک واحد موجود را انتخاب کنید.',
        ];
    }

    protected function legacyRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:20', 'unique:weights'],
            'weight_value' => ['required', 'numeric', 'min:0'],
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
