<?php

namespace Modules\Shop\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Shop\Services\IranLocations;

class UpdateShopRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $locations = IranLocations::all();
        $province = $this->input('province');

        return [
            'name' => ['required', 'string', 'max:191'],
            'telephone' => ['nullable', 'regex:/^\\+?[0-9]{5,20}$/'],
            'email' => ['required', 'email','max:191'],
            'country' => ['required', Rule::in(['ایران'])],
            'province' => ['required', 'string', Rule::in(array_keys($locations))],
            'city' => ['required', 'string', Rule::in(is_string($province) ? ($locations[$province] ?? []) : [])],
            'address' => ['required', 'string', 'max:191'],
            'codepost' => ['nullable', 'string','max:191'],
        ];
    }

    public function messages(): array
    {
        return [
            'country.in' => 'کشور فروشگاه باید ایران باشد.',
            'province.in' => 'یکی از استان‌های ایران را انتخاب کنید.',
            'city.in' => 'شهر باید از استان انتخاب‌شده باشد.',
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
