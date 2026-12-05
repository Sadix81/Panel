<?php

namespace Modules\Rating\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Product\Models\Product;

class RecalculateRatings implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 86400;

    public function handle(): void
    {
        Product::withAvg('rates', 'rating')->chunkById(250, function ($products) {
            foreach ($products as $product) {
                DB::table('rate_products')->updateOrInsert(['product_id' => $product->id], [
                    'totalrating' => round((float) $product->rates_avg_rating, 2),
                    'updated_at' => now(),
                ]);
            }
        });
    }
}
