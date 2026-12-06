<?php

namespace Modules\Auth\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Database\Eloquent\Collection;

class DemoBuyerSeeder extends Seeder
{
    public const NAMES = [
        'demo-buyer-01' => 'نیلوفر احمدی',
        'demo-buyer-02' => 'آرش رضایی',
        'demo-buyer-03' => 'نگار کریمی',
        'demo-buyer-04' => 'سینا حسینی',
        'demo-buyer-05' => 'سارا محمدی',
    ];

    public function run(): void
    {
        foreach (self::NAMES as $username => $name) {
            User::firstOrCreate(['username' => $username], [
                'lastname' => $name,
                'email' => $username.'@example.test',
                'mobile' => '090010000'.substr($username, -2),
                'password' => 'DemoBuyer123!',
                'email_verified_at' => now(),
                'country' => 'ایران', 'province' => 'تهران', 'city' => 'تهران',
                'address' => 'نشانی نمونه برای آزمایش فاکتور',
            ]);
        }
    }

    public static function buyers(): Collection
    {
        $emails = array_map(fn ($username) => $username.'@example.test', array_keys(self::NAMES));

        return User::whereIn('username', array_keys(self::NAMES))->whereIn('email', $emails)
            ->orderBy('username')->get();
    }
}
