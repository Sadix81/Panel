<?php

namespace Modules\Auth\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Services\AccountChallenges;
use Modules\Auth\Services\CustomerSms;

class CustomerAuthController
{
    public function __construct(private CustomerSms $sms, private AccountChallenges $challenges) {}

    private function local(Request $request): bool
    {
        return app()->environment('local') && in_array($request->ip(), ['127.0.0.1', '::1'], true);
    }

    private function requireSms(): void
    {
        if (! $this->sms->available()) {
            throw ValidationException::withMessages(['mobile' => 'ارسال پیامک هنوز فعال نیست. در صورت ثبت ایمیل، از ایمیل استفاده کنید.']);
        }
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:90',
            'mobile' => ['required', 'regex:/^09[0-9]{9}$/', 'unique:users,mobile'],
            'email' => 'nullable|email|max:190|unique:users,email',
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ], ['mobile.regex' => 'شماره همراه ۱۱ رقمی با ۰۹ وارد کنید.', 'password.confirmed' => 'تکرار رمز عبور یکسان نیست.']);
        $data['password'] = Hash::make($data['password']);
        if ($this->local($request)) {
            return $this->create($data, false);
        }

        $this->requireSms();
        $id = (string) Str::uuid();
        $code = (string) random_int(100000, 999999);
        $key = 'customer-signup:'.$id;
        Cache::put($key, ['data' => Crypt::encrypt($data), 'code' => Hash::make($code)], now()->addMinutes(5));
        $this->sms->send($data['mobile'], $code);

        return response()->json(['challenge_id' => $id], 202);
    }

    public function confirm(Request $request)
    {
        $input = $request->validate(['challenge_id' => 'required|uuid', 'code' => 'required|digits:6']);
        $key = 'customer-signup:'.$input['challenge_id'];

        return Cache::lock($key.':lock', 15)->block(3, function () use ($key, $input) {
            $pending = Cache::get($key);
            if (! $pending || ! Hash::check($input['code'], $pending['code'])) {
                if ($pending) {
                    Cache::add($key.':attempts', 0, 300);
                    if (Cache::increment($key.':attempts') >= 5) {
                        Cache::forget($key);
                    }
                }
                throw ValidationException::withMessages(['code' => 'کد نامعتبر یا منقضی شده است.']);
            }
            Cache::forget($key);
            Cache::forget($key.':attempts');

            return $this->create(Crypt::decrypt($pending['data']), true);
        });
    }

    private function create(array $data, bool $verified)
    {
        validator($data, ['mobile' => 'unique:users,mobile', 'email' => 'nullable|unique:users,email'])->validate();
        $name = Str::squish($data['name']);
        if (User::where('username', $name)->exists()) {
            $name .= '-'.Str::random(8);
        }
        $user = new User(['username' => $name, 'lastname' => '', 'mobile' => $data['mobile'],
            'email' => $data['email'] ?? null, 'password' => $data['password']]);
        $user->mobile_signup = true;
        $user->mobile_verified_at = $verified ? now() : null;
        $user->saveOrFail();

        return response()->json(['__token__' => $user->createToken('storefront')->accessToken], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['identifier' => 'required|string|max:190', 'password' => 'required|string|max:200']);
        $key = $data['identifier'];
        $column = str_contains($key, '@') ? 'email' : (preg_match('/^09[0-9]{9}$/', $key) ? 'mobile' : 'username');
        $users = User::where($column, $key)->doesntHave('roles')->doesntHave('permissions')->limit(2)->get();
        $user = $users->count() === 1 ? $users->first() : null;
        abort_unless($user && Hash::check($data['password'], $user->password)
            && ($user->mobile_signup ? ($user->mobile_verified_at || $this->local($request)) : $user->email_verified_at), 401);
        if ($user->twofactor) {
            return response()->json(['challenge_id' => $this->challenges->issue($user, 'login'), 'twofactor_required' => true], 202);
        }

        return response()->json(['__token__' => $user->createToken('storefront')->accessToken]);
    }

    public function forgot(Request $request)
    {
        $input = $request->validate(['identifier' => ['required', 'string', 'max:190']]);
        $key = $input['identifier'];
        $sms = ! str_contains($key, '@');
        validator(['identifier' => $key], ['identifier' => $sms ? 'regex:/^09[0-9]{9}$/' : 'email'],
            ['identifier.*' => 'ایمیل یا شماره همراه معتبر وارد کنید.'])->validate();
        if ($sms) {
            $this->requireSms();
        }

        $users = User::where($sms ? 'mobile' : 'email', $key)->doesntHave('roles')->doesntHave('permissions')->limit(2)->get();
        $user = $users->count() === 1 ? $users->first() : null;
        $id = $user ? $this->challenges->issueReset($user, $sms ? $this->sms : null) : (string) Str::uuid();

        return response()->json(['challenge_id' => $id], 202);
    }
}
