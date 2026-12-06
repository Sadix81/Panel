<?php

namespace Modules\Shop\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\Shop\Models\Shop;

class ShopDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! Shop::exists()) {
            Shop::create([
                'name' => 'فروشگاه نمونه',
                'email' => User::where('username', 'admin')->value('email') ?? 'demo-shop@example.test',
                'telephone' => '02112345678',
                'country' => 'ایران',
                'province' => 'تهران',
                'city' => 'تهران',
                'address' => 'نشانی نمونه فروشگاه',
            ]);
        }
    }
}
