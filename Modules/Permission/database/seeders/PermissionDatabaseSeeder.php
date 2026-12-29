<?php

namespace Modules\Permission\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::transaction(function () {
            foreach (config('panel.permissions') as $name) {
                Permission::findOrCreate($name, 'api');
            }
            foreach (config('panel.roles') as $name => $permissions) {
                Role::findOrCreate($name, 'api')->syncPermissions($permissions);
            }

            // Existing moderators stay on their former support scope until reassigned.
            $legacy = Role::where('guard_name', 'api')->where('name', 'Moderator')->first();
            $legacy?->syncPermissions(['comments.update', 'comments.delete', 'tickets.view', 'tickets.reply']);
            $roles = array_keys(config('panel.staff_roles'));
            if ($legacy) {
                $roles[] = $legacy->name;
            }
            User::role($roles, 'api')
                ->whereHas('permissions')->eachById(fn (User $staff) => $staff->syncPermissions([]));
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
