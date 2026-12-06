<?php

namespace Modules\Comment\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Auth\Database\Seeders\DemoBuyerSeeder;
use Modules\Comment\Models\Comment;
use Modules\Product\Models\Product;

class CommentDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $products = Product::where('code', 'like', 'DEMO-%')->orderBy('code')->limit(10)->pluck('id');
        foreach (DemoBuyerSeeder::buyers() as $index => $buyer) {
            foreach ($products->slice($index * 2, 2) as $offset => $productId) {
                Comment::firstOrCreate(['user_id' => $buyer->id, 'product_id' => $productId, 'parent_id' => null], [
                    'text' => $offset % 2 ? 'جنس پارچه خوب است. جدول سایزها را هم اضافه کنید.' : 'رنگ و مشخصات با توضیحات محصول هماهنگ بود.',
                    'status' => $offset % 2 === 0,
                ]);
            }
        }
    }
}
