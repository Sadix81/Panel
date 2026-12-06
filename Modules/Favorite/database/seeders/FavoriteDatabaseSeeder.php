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
        $shared = Product::whereIn('code', ['DEMO-004', 'DEMO-006', 'DEMO-008'])->pluck('id');
        $products = Product::where('code', 'like', 'DEMO-%')->whereNotIn('id', $shared)->orderBy('code')->limit(15)->pluck('id');
        foreach (DemoBuyerSeeder::buyers() as $index => $buyer) {
            foreach ($shared->concat($products->slice($index, 1)) as $productId) {
                Favorite::firstOrCreate(['user_id' => $buyer->id, 'product_id' => $productId]);
            }
        }
    }
}
