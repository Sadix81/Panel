<?php

namespace Modules\Auth\Services;

use Illuminate\Validation\ValidationException;

class CustomerSms
{
    // Replace this binding with the store's SMS provider when it is provisioned.
    public function available(): bool
    {
        return false;
    }

    public function send(string $mobile, string $code): void
    {
        throw ValidationException::withMessages(['mobile' => 'ارسال پیامک هنوز فعال نیست.']);
    }
}
