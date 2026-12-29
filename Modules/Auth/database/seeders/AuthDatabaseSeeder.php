<?php

namespace Modules\Auth\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Role;

class AuthDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        DB::transaction(function () {
            $admin = User::firstOrCreate(['username' => 'admin'], [
                'lastname' => 'مدیر آزمایشی',
                'email' => config('panel.demo_admin_email'),
                'mobile' => '09000000000',
                'password' => '@Dmin123',
                'email_verified_at' => now(),
            ]);

            if ($admin->wasRecentlyCreated) {
                $admin->assignRole(Role::findOrCreate('SuperAdmin', 'api'));
            } elseif (! $admin->hasRole('SuperAdmin')) {
                throw new RuntimeException('The username admin already belongs to a non-admin account.');
            }
        });
    }
}
