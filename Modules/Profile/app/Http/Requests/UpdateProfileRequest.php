<?php

namespace Modules\Profile\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function rules(): array
    {
        $user = $this->user();
        $locked = config('installations.mode') === 'store' && ($user->roles()->exists() || $user->permissions()->exists());

        return [
            'username' => ['nullable', 'max:100', 'string', Rule::unique('users')->ignore($this->user()->id)],
            'lastname' => ['nullable', 'max:100', 'string', Rule::unique('users')->ignore($this->user()->id)],
            'mobile' => ['nullable', 'regex:/[0-9]{10}/', 'digits:11', Rule::unique('users')->ignore($this->user()->id)],
            'current_password' => ['required_with:email,twofactor', 'current_password:api'],
            'email' => $locked ? ['prohibited'] : ['nullable', 'email', Rule::unique('users')->ignore($user->id)],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif', 'max:10240'], // Max size 10MB
            'twofactor' => ['nullable', 'integer', 'in:0,1'],
            'country' => ['sometimes', 'required', 'string', 'max:100'],
            'province' => ['sometimes', 'required', 'string', 'max:50'],
            'city' => ['sometimes', 'required', 'string'],
            'address' => ['sometimes', 'required', 'string', 'max:1000'],
            'codepost' => [
                'nullable',
                'string',
                Rule::unique('users')->ignore($this->user()->id)->where(function ($query) {
                    return $query->where('codepost', '<>', $this->codepost);
                }),
            ]
        ];
    }

    public function messages(): array
    {
        return ['email.prohibited' => 'تغییر ایمیل فروشگاه از پنل مرکزی انجام می‌شود.'];
    }

    public function authorize(): bool
    {
        return true;
    }
}
