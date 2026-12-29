<?php

namespace Modules\Product\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Product\Models\Product;

class MatchDemoCatalogPhotosSeeder extends Seeder
{
    private const PREFIX = 'images/demo/fashion/';
    private const GALLERY = [
        'DEMO-JEANS' => 'denim-detail.jpg', 'DEMO-004' => 'pants-5.jpg',
        'DEMO-006' => 'pants-4.jpg', 'DEMO-011' => 'pants-2.jpg',
        'DEMO-013' => 'pants-3.jpg', 'DEMO-018' => 'pants-5.jpg',
        'DEMO-020' => 'tee-3.jpg', 'DEMO-023' => 'pants-3.jpg',
        'DEMO-025' => 'tee-4.jpg', 'DEMO-027' => 'long-2.jpg',
        'DEMO-030' => 'tee-5.jpg', 'DEMO-032' => 'long-3.jpg',
        'DEMO-034' => 'pants-5.jpg', 'DEMO-037' => 'long-2.jpg',
        'DEMO-039' => 'pants-1.jpg',
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing') || config('installations.mode') !== 'store') {
            return;
        }

        DB::transaction(function () {
            Product::where('code', 'STYLE-TEE-01')->where('name', 'تی‌شرت سفید ساده سفید')
                ->update(['name' => 'تی‌شرت ساده سفید']);
            foreach (Product::where('code', 'like', 'DEMO-%')->lockForUpdate()->get() as $product) {
                $number = (int) substr($product->code, -3);
                $photo = match (true) {
                    str_contains($product->name, 'آستین‌بلند') => 'long-'.(intdiv($number, 5) % 5 + 1).'.jpg',
                    str_contains($product->name, 'تی‌شرت') => 'tee-'.(intdiv($number, 5) % 5 + 1).'.jpg',
                    str_contains($product->name, 'کتان') => 'pants-3.jpg',
                    str_contains($product->name, 'آزاد') => $number % 2 ? 'pants-4.jpg' : 'pants-2.jpg',
                    str_contains($product->name, 'جین') => 'pants-1.jpg',
                    str_contains($product->name, 'شلوار') => $number % 2 ? 'pants-5.jpg' : 'pants-1.jpg',
                    default => null,
                };
                if (! $photo) {
                    continue;
                }
                $path = self::PREFIX.$photo;
                if (! $product->thumbnail || str_starts_with($product->thumbnail, 'images/demo/lebasino/look-')) {
                    $product->update(['thumbnail' => $path]);
                }
                if ($product->thumbnail !== $path || ! isset(self::GALLERY[$product->code])) {
                    continue;
                }
                $gallery = self::PREFIX.self::GALLERY[$product->code];
                $attributes = ['image_url' => $gallery, 'image_type' => 'image/jpeg', 'image_size' => filesize(public_path($gallery))];
                $previous = $product->images()->where(function ($query) use ($path) {
                    $query->where('image_url', $path)->orWhere('image_url', 'like', 'images/demo/lebasino/look-%');
                })->first();
                if ($previous) {
                    $previous->update($attributes);
                } elseif (! $product->images()->exists()) {
                    $product->images()->create($attributes);
                }
            }
        });
    }
}
