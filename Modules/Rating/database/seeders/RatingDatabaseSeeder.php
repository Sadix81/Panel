<?php

namespace Modules\Rating\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Auth\Database\Seeders\DemoBuyerSeeder;
use Modules\Product\Models\Product;
use Modules\Rating\Jobs\RecalculateRatings;
use Modules\Rating\Models\Rate;

class RatingDatabaseSeeder extends Seeder
{
    public function run(RecalculateRatings $ratings): void
    {
        $products = Product::where('code', 'like', 'DEMO-%')->orderBy('code')->limit(18)->pluck('id');
        foreach (DemoBuyerSeeder::buyers() as $index => $buyer) {
            foreach ($products->slice($index * 3, 6) as $offset => $productId) {
                Rate::firstOrCreate(['user_id' => $buyer->id, 'product_id' => $productId], ['rating' => 3 + $offset % 3]);
            }
        }
        $ratings->handle();
    }
}
