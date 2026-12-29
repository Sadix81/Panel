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

    public function invite(Request $request, User $user, \Modules\Auth\Services\AccountChallenges $challenges)
    {
        $this->checkTarget($request, $user);
        abort_if($user->email_verified_at, 409);
        $challenges->issue($user, 'invite');

        return response()->noContent();
    }

    public function index()
    {
        return User::whereHas('roles')->with('roles:id,name')->orderBy('username')
            ->paginate(\App\Support\PanelList::limit(), ['id', 'username', 'lastname', 'email', 'mobile']);
    }

    private function roleOptions(Request $request): array
    {
        $options = config('panel.staff_roles');
        if (! $request->user()->hasRole('SuperAdmin', 'api')) {
            unset($options['Admin']);
        }

        return $options;
    }

    public function roles(Request $request)
    {
        $options = $this->roleOptions($request);

        return Role::where('guard_name', 'api')->whereIn('name', array_keys($options))
            ->with('permissions:id,name')->orderBy('id')->get(['id', 'name'])
            ->map(fn (Role $role) => [...$role->toArray(), ...$options[$role->name]]);
    }

    private function checkTarget(Request $request, User $user): void
    {
        abort_if($request->user()->is($user) || $user->hasRole('SuperAdmin', 'api'), 403);
        $allowed = [...array_keys($this->roleOptions($request)), 'Moderator'];
        $roles = $user->getRoleNames();
        abort_unless($roles->isNotEmpty() && $roles->diff($allowed)->isEmpty(), 403);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['role' => ['required', Rule::in(array_keys($this->roleOptions($request)))],
            'permissions' => 'prohibited',
            'email' => 'required|email|max:191|unique:users', 'username' => 'required|string|max:100|unique:users',
            'lastname' => 'required|string|max:100', 'mobile' => 'required|digits:11|unique:users',
            'password' => ['sometimes', Password::min(12)->mixedCase()->numbers()]]);
        $this->canDelegate($request, $data['role']);
        $role = $data['role'];
        unset($data['role'], $data['permissions']);
        $invite = ! isset($data['password']);
        $data['password'] ??= \Illuminate\Support\Str::random(48);
        $user = DB::transaction(fn () => User::create([...$data, 'email_verified_at' => $invite ? null : now()])->assignRole($role));
        if ($invite) {
            app(\Modules\Auth\Services\AccountChallenges::class)->issue($user, 'invite');
        }

        return response()->json($user->only(['id', 'username', 'email']), 201);
    }

    private function canDelegate(Request $request, string $role): void
    {
        $required = Role::findByName($role, 'api')->permissions()->pluck('name');
        abort_unless($required->every(fn ($permission) => $request->user()->can($permission)), 403);
    }

    public function access(User $user, Request $request)
    {
        $data = $request->validate(['role' => ['required', Rule::in(array_keys($this->roleOptions($request)))],
            'permissions' => 'prohibited']);
        $this->canDelegate($request, $data['role']);

        return DB::transaction(function () use ($request, $user, $data) {
            $staff = User::lockForUpdate()->findOrFail($user->id);
            $this->checkTarget($request, $staff);
            $staff->syncRoles([$data['role']]);
            $staff->syncPermissions([]);

            return $staff->getAllPermissions()->pluck('name');
        });
    }
}
