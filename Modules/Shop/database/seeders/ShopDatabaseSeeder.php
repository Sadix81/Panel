<?php

namespace Modules\Shop\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shop\Models\Shop;

class ShopDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! Shop::exists()) {
            Shop::create([
                'name' => 'فروشگاه نمونه',
                'email' => 'demo-shop@example.test',
                'telephone' => '02112345678',
                'country' => 'ایران',
                'province' => 'تهران',
                'city' => 'تهران',
                'address' => 'نشانی نمونه فروشگاه',
            ]);
        }
    }
}
