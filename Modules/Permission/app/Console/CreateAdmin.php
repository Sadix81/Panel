<?php

namespace Modules\Permission\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Modules\Permission\Database\Seeders\PermissionDatabaseSeeder;

class CreateAdmin extends Command
{
    protected $signature = 'panel:admin {email} {username} {mobile}';

    public function handle(): void
    {
        $fields = $this->arguments();
        $fields['password'] = $this->secret('New administrator password');
        Validator::make($fields, [
            'email' => 'required|email|unique:users,email', 'username' => 'required|string|max:100|unique:users,username',
            'mobile' => 'required|digits:11|unique:users,mobile', 'password' => ['required', Password::min(12)->mixedCase()->numbers()],
        ])->validate();
        DB::transaction(function () use ($fields) {
            app(PermissionDatabaseSeeder::class)->run();
            User::create([...$fields, 'lastname' => $fields['username'], 'email_verified_at' => now()])->assignRole('SuperAdmin');
        });
        $this->info('Administrator created.');
    }
}
