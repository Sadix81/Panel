<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Modules\Auth\Services\AccountChallenges;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Auth\Http\Requests\RegisterRequest;

class AuthController extends Controller
{
    public function __construct(private AccountChallenges $challenges) {}

    public function register(RegisterRequest $request)
    {
        $user = User::create($request->safe()->except(['email_verified_at', 'avatar']));

        return response()->json(['challenge_id' => $this->challenges->issue($user, 'verify')], 201);
    }

    public function resend(Request $request)
    {
        $email = $request->validate(['email' => 'required|email'])['email'];
        $user = User::where('email', $email)->whereNull('mobile_signup')->whereNull('email_verified_at')->first();

        return response()->json(['challenge_id' => $user ? $this->challenges->issue($user, 'verify') : (string) Str::uuid()], 202);
    }

    public function login(Request $request)
    {
        $request->validate(['email' => 'nullable|required_without:username|email', 'username' => 'nullable|required_without:email|string', 'password' => 'required|string']);
        $user = $request->filled('email') ? User::where('email', $request->email)->first() : User::where('username', $request->username)->first();
        abort_unless($user && Hash::check($request->password, $user->password) && $user->email_verified_at, 401);
        if ($user->twofactor) {
            return response()->json(['challenge_id' => $this->challenges->issue($user, 'login'), 'twofactor_required' => true], 202);
        }

        return $this->token($user);
    }

    public function verifyLogin(Request $request)
    {
        $data = $request->validate(['challenge_id' => 'required|uuid', 'code' => 'required|digits:6']);

        return $this->challenges->consume($data['challenge_id'], $data['code'], 'login', fn (User $user) => $this->token($user));
    }

    public function verifyEmail(Request $request)
    {
        $data = $request->validate(['challenge_id' => 'required|uuid', 'code' => 'required|digits:6']);

        return $this->challenges->consume($data['challenge_id'], $data['code'], 'verify', function (User $user) {
            $user->update(['email_verified_at' => now()]);

            return response()->noContent();
        });
    }

    private function token(User $user)
    {
        return response()->json(['__token__' => $user->createToken('panel')->accessToken]);
    }

    public function twoFactor(Request $request)
    {
        $data = $request->validate(['enabled' => 'required|boolean', 'current_password' => 'required|string']);
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->email_verified_at && Hash::check($data['current_password'], $user->password), 403);
            $user->update(['twofactor' => $data['enabled']]);
            AccountChallenges::revoke($user);
        });

        return response()->noContent();
    }

    public function logout(Request $request)
    {
        $request->user()->token()->revoke();

        return response()->noContent();
    }
}
