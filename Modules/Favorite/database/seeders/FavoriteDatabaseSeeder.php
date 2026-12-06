<?php

namespace Modules\Favorite\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Auth\Database\Seeders\DemoBuyerSeeder;
use Modules\Favorite\Models\Favorite;
use Modules\Product\Models\Product;

class FavoriteDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $products = Product::where('code', 'like', 'DEMO-%')->orderBy('code')->limit(25)->pluck('id');
        foreach (DemoBuyerSeeder::buyers() as $index => $buyer) {
            foreach ($products->slice($index * 4, 4) as $productId) {
                Favorite::firstOrCreate(['user_id' => $buyer->id, 'product_id' => $productId]);
            }
        }
    }
}
