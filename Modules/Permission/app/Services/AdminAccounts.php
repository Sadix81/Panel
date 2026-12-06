<?php

namespace Modules\Permission\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Modules\Auth\Services\AccountChallenges;
use Modules\Shop\Models\Shop;

class AdminAccounts
{
    public function update(int $id, array $fields, string $actor): User
    {
        return DB::transaction(function () use ($id, $fields, $actor) {
            $admin = User::lockForUpdate()->findOrFail($id);
            abort_unless($admin->hasRole('SuperAdmin', 'api'), 403);
            $data = Validator::make($fields, [
                'username' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('users')->ignore($id)],
                'email' => ['sometimes', 'required', 'email', 'max:191', Rule::unique('users')->ignore($id)],
                'password' => ['sometimes', 'required', Password::min(12)->mixedCase()->numbers()],
            ])->validate();
            abort_unless($data, 422);
            if (isset($data['email']) && str_starts_with($actor, 'central:') && config('installations.mode') === 'store') {
                $shop = Shop::lockForUpdate()->first();
                if ($shop && ($shop->email === $admin->email || User::role('SuperAdmin', 'api')->count() === 1)) {
                    $shop->update(['email' => $data['email']]);
                }
            }
            $admin->update($data);
            AccountChallenges::revoke($admin);
            DB::table('panel_audits')->insert(['actor' => $actor, 'action' => 'superadmin.update.'.implode(',', array_keys($data)),
                'target' => (string) $id, 'created_at' => now(), 'updated_at' => now()]);

            return $admin;
        });
    }
}
