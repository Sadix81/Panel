<?php

namespace Modules\Permission\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Modules\Permission\Services\AdminAccounts;
use Spatie\Permission\Models\Role;

class StaffController
{
    public function self(Request $request, AdminAccounts $accounts)
    {
        $rules = ['current_password' => 'required|string'];
        if (config('installations.mode') === 'store') {
            $rules['email'] = 'prohibited';
        }
        $password = $request->validate($rules, ['email.prohibited' => 'تغییر ایمیل فروشگاه از پنل مرکزی انجام می‌شود.'])['current_password'];
        abort_unless(Hash::check($password, $request->user()->password), 403);

        return $accounts->update($request->user()->id, $request->only(['email', 'username', 'password']), 'local:'.$request->user()->id)->only(['id', 'username', 'email']);
    }

    public function accept(Request $request, \Modules\Auth\Services\AccountChallenges $challenges)
    {
        $data = $request->validate(['challenge_id' => 'required|uuid', 'code' => 'required|digits:6',
            'password' => ['required', Password::min(12)->mixedCase()->numbers()]]);

        return $challenges->consume($data['challenge_id'], $data['code'], 'invite', function (User $user) use ($data) {
            $user->update(['password' => $data['password'], 'email_verified_at' => now()]);

            return response()->noContent();
        });
    }

    public function invite(User $user, \Modules\Auth\Services\AccountChallenges $challenges)
    {
        abort_unless(! $user->email_verified_at && $user->hasAnyRole(['Employee', 'Accountant', 'Moderator']), 409);
        $challenges->issue($user, 'invite');

        return response()->noContent();
    }

    public function index()
    {
        return User::whereHas('roles')->with('roles:id,name', 'permissions:id,name')->orderBy('username')
            ->paginate(\App\Support\PanelList::limit(), ['id', 'username', 'lastname', 'email', 'mobile']);
    }

    public function roles()
    {
        return Role::where('guard_name', 'api')->with('permissions:id,name')->get(['id', 'name']);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['role' => ['required', Rule::in(['Employee', 'Moderator', 'Accountant'])],
            'email' => 'required|email|max:191|unique:users', 'username' => 'required|string|max:100|unique:users',
            'lastname' => 'required|string|max:100', 'mobile' => 'required|digits:11|unique:users',
            'password' => ['sometimes', Password::min(12)->mixedCase()->numbers()]]);
        $this->canDelegate($request, $data['role'], []);
        $role = $data['role'];
        unset($data['role']);
        $invite = ! isset($data['password']);
        $data['password'] ??= \Illuminate\Support\Str::random(48);
        $user = DB::transaction(fn () => User::create([...$data, 'email_verified_at' => $invite ? null : now()])->assignRole($role));
        if ($invite) {
            app(\Modules\Auth\Services\AccountChallenges::class)->issue($user, 'invite');
        }

        return response()->json($user->only(['id', 'username', 'email']), 201);
    }

    private function canDelegate(Request $request, string $role, array $extra): void
    {
        $required = Role::findByName($role, 'api')->permissions()->pluck('name')->merge($extra);
        abort_unless($required->every(fn ($permission) => $request->user()->can($permission)), 403);
    }

    public function access(User $user, Request $request)
    {
        abort_if($user->hasRole('SuperAdmin', 'api'), 403);
        $data = $request->validate(['role' => ['required', Rule::in(['Employee', 'Accountant', 'Moderator'])],
            'permissions' => 'sometimes|array', 'permissions.*' => [Rule::in(config('panel.permissions'))]]);
        $this->canDelegate($request, $data['role'], $data['permissions'] ?? []);
        DB::transaction(function () use ($user, $data) {
            $user->syncRoles([$data['role']]);
            if (isset($data['permissions'])) {
                $user->syncPermissions($data['permissions']);
            }
        });

        return $user->getAllPermissions()->pluck('name');
    }
}
