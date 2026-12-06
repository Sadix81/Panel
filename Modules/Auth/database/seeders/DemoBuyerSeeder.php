<?php

namespace Modules\Auth\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Database\Eloquent\Collection;

class DemoBuyerSeeder extends Seeder
{
    public const TOTAL = 40;

    public const NAMES = [
        'demo-buyer-01' => 'نیلوفر احمدی',
        'demo-buyer-02' => 'آرش رضایی',
        'demo-buyer-03' => 'نگار کریمی',
        'demo-buyer-04' => 'سینا حسینی',
        'demo-buyer-05' => 'سارا محمدی',
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $firstNames = ['مریم', 'رضا', 'مهسا', 'امیر', 'مینا', 'نوید', 'بهار'];
        $lastNames = ['مرادی', 'جعفری', 'صادقی', 'اکبری', 'کریمی', 'قاسمی'];
        for ($number = 1; $number <= self::TOTAL; $number++) {
            $username = sprintf('demo-buyer-%02d', $number);
            $name = self::NAMES[$username] ?? $firstNames[($number - 6) % 7].' '.$lastNames[intdiv($number - 6, 7)];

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

    public static function buyers(int $count = 5): Collection
    {
        $usernames = array_map(fn ($number) => sprintf('demo-buyer-%02d', $number), range(1, $count));

        return User::whereIn('username', $usernames)->orderBy('username')->get()
            ->filter(fn (User $user) => $user->email === $user->username.'@example.test')->values();
    }
}
