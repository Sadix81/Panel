<?php

namespace Modules\ForgotPassword\Http\Controllers;

use App\Models\User;
use Modules\Auth\Services\AccountChallenges;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class ForgotPasswordController
{
    public function __construct(private AccountChallenges $challenges) {}

    public function forgotpassword(Request $request)
    {
        $email = $request->validate(['email' => 'required|email'])['email'];
        $user = User::where('email', $email)->first();

        return response()->json(['challenge_id' => $user ? $this->challenges->issue($user, 'reset') : (string) Str::uuid()], 202);
    }

    public function verify_password_otp_code(Request $request)
    {
        $data = $request->validate(['challenge_id' => 'required|uuid', 'code' => 'required|digits:6']);

        return $this->challenges->consume($data['challenge_id'], $data['code'], 'reset', fn (User $user) => $this->challenges->resetGrant($user));
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate(['challenge_id' => 'required|uuid', 'reset_token' => 'required|string|size:64',
            'password' => ['required', Password::min(8)->mixedCase()->numbers()], 'confirmpassword' => 'required|same:password']);

        return $this->challenges->consume($data['challenge_id'], $data['reset_token'], 'change-password', function (User $user) use ($data) {
            $user->update(['password' => $data['password']]);
            AccountChallenges::revoke($user);

            return response()->noContent();
        });
    }
}
