<?php

namespace Modules\Promotion\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DiscountallProductRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:0,1'],
            'type' => ['required_if:status,1', 'nullable', 'in:percentage,fixed'],
            'amount' => ['required_if:status,1', 'nullable', $this->type === 'fixed' ? 'integer' : 'numeric', 'decimal:0,2', 'max:99000000000', 'gt:0'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d,Y-m-d H:i'],
            'end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d,Y-m-d H:i'],
        ];
    }

    public function messages()
    {
        return [
            'type.in' => 'نوع تخفیف باید درصدی یا ثابت باشد.',
            'amount.numeric' => 'مقدار تخفیف باید یک عدد باشد.',
            'amount.gt' => 'مقدار تخفیف باید بزرگ‌تر از صفر باشد.',
        ];
    }
}
