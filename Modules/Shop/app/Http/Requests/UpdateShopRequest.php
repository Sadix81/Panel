<?php

namespace Modules\Shop\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateShopRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:191'],
            'telephone' => ['nullable', 'regex:/^\\+?[0-9]{5,20}$/'],
            'email' => ['required', 'email','max:191'],
            'country' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:50'],
            'city' => ['required', 'string', 'max:191'],
            'address' => ['required', 'string', 'max:191'],
            'codepost' => ['nullable', 'string','max:191'],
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
