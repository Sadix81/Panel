<?php

namespace Modules\Product\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Product\Models\Product;

class DemoProductPhotoSeeder extends Seeder
{
    private const PHOTOS = [
        'DEMO-JEANS' => [7, 14],
        'DEMO-TSHIRT' => [10],
        'DEMO-CHINOS' => [45],
        'DEMO-004' => [25, 32],
        'DEMO-005' => [37],
        'DEMO-006' => [16, 23],
        'DEMO-007' => [22],
        'DEMO-008' => [55],
        'DEMO-009' => [8],
        'DEMO-010' => [44],
        'DEMO-011' => [11, 18],
        'DEMO-012' => [36],
        'DEMO-013' => [2, 9],
        'DEMO-014' => [20],
        'DEMO-015' => [54],
        'DEMO-016' => [1],
        'DEMO-017' => [43],
        'DEMO-018' => [4, 49],
        'DEMO-019' => [35],
        'DEMO-020' => [46, 51],
        'DEMO-021' => [19],
        'DEMO-022' => [53],
        'DEMO-023' => [6, 13],
        'DEMO-024' => [41],
        'DEMO-025' => [48, 52],
        'DEMO-026' => [33],
        'DEMO-027' => [34, 40],
        'DEMO-028' => [17],
        'DEMO-029' => [50],
        'DEMO-030' => [12, 26],
        'DEMO-031' => [39],
        'DEMO-032' => [30, 42],
        'DEMO-033' => [29],
        'DEMO-034' => [21, 28],
        'DEMO-035' => [15],
        'DEMO-036' => [47],
        'DEMO-037' => [5, 31],
        'DEMO-038' => [38],
        'DEMO-039' => [3, 24],
        'DEMO-040' => [27],
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing') || config('installations.mode') !== 'store') {
            return;
        }

        DB::transaction(function () {
            $products = Product::whereIn('code', array_keys(self::PHOTOS))->orderBy('id')->lockForUpdate()->get();
            foreach ($products as $product) {
                foreach (self::PHOTOS[$product->code] as $position => $number) {
                    $path = sprintf('images/demo/lebasino/look-%02d.webp', $number);
                    if (! is_file(public_path($path))) {
                        continue;
                    }
                    if ($position === 0 && ! $product->thumbnail) {
                        $product->update(['thumbnail' => $path]);
                    } elseif ($product->thumbnail !== $path) {
                        $product->images()->firstOrCreate(['image_url' => $path], [
                            'image_type' => 'image/webp',
                            'image_size' => filesize(public_path($path)),
                        ]);
                    }
                }
            }
        });
    }
}
