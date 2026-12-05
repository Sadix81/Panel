<?php

namespace Modules\Permission\Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (config('panel.permissions') as $name) {
            Permission::findOrCreate($name, 'api');
        }
        foreach (config('panel.roles') as $name => $permissions) {
            Role::findOrCreate($name, 'api')->givePermissionTo($permissions);
        }
    }
}
