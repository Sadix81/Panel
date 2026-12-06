<?php

namespace Modules\Discount\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Discount\Models\Discount;

class DiscountDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $coupons = [
            'DEMO10' => ['type' => 'percentage', 'amount' => 10, 'minimum_purchase' => 1000000],
            'DEMO50000' => ['type' => 'fixed', 'amount' => 500000, 'minimum_purchase' => 2000000],
            'DEMO15' => ['type' => 'percentage', 'amount' => 15, 'minimum_purchase' => 3000000],
        ];

        foreach ($coupons as $name => $coupon) {
            Discount::firstOrCreate(['name' => $name], [
                ...$coupon, 'status' => true, 'usage_limit' => 50, 'used_count' => 0,
            ]);
        }
    }
}
