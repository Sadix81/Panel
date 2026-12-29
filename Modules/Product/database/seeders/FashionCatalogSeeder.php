<?php

namespace Modules\Product\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Brand\Models\Brand;
use Modules\Category\Models\Category;
use Modules\Color\Models\Color;
use Modules\Material\Models\Material;
use Modules\Product\Models\Product;
use Modules\Product\Repository\ProductRepository;
use Modules\Product\Repository\Variants;
use Modules\Size\Models\Size;

class FashionCatalogSeeder extends Seeder
{
    private const COLORS = [
        'سفید' => '#FFFFFF', 'مشکی' => '#161616', 'سبز' => '#378455', 'آبی' => '#386BC1',
        'قرمز' => '#D32738', 'کرم' => '#E8D8BD', 'نارنجی' => '#EA7539', 'صورتی' => '#E9A5B5',
        'سرمه‌ای' => '#23324A', 'زرشکی' => '#8F203E', 'قهوه‌ای' => '#764431', 'زرد' => '#F7C939',
    ];

    public function run(Variants $variants, ProductRepository $products): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $groups = json_decode(file_get_contents(__DIR__.'/data/fashion.json'), true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($groups, $variants, $products) {
            $root = $this->category('پوشاک', 'jacket-1.jpg');
            $created = [];
            foreach ($groups as $group) {
                $shoes = $group['slug'] === 'shoe';
                $category = $this->category($group['category'], $group['items'][0]['file'], $shoes ? null : $root->id);
                $sizes = $shoes ? ['40', '41', '42', '43'] : ['M', 'L', 'XL'];
                foreach ($group['items'] as $i => $item) {
                    $code = 'STYLE-'.strtoupper($group['slug']).'-0'.($i + 1);
                    if (Product::withTrashed()->where('code', $code)->exists()) {
                        continue;
                    }
                    $fabric = match (true) {
                        $group['slug'] === 'pants' && $i === 0 => 'جین',
                        $shoes && in_array($i, [0, 2]) => 'مش تنفسی',
                        $shoes && $i === 4 => 'برزنت',
                        default => $group['material'],
                    };
                    $material = Material::firstOrCreate(['title' => $fabric]);
                    $name = $item['name'];
                    $product = Product::create(['name' => $name, 'code' => $code, 'status' => true,
                        'description' => "{$name} از جنس {$fabric}، با دو رنگ و چند سایز عرضه می‌شود. رنگ و سایز دلخواهتان را برای مشاهدهٔ قیمت و موجودی همان ترکیب انتخاب کنید.",
                        'thumbnail' => 'images/demo/fashion/'.$item['file']]);
                    $created[] = $product->id;
                    $product->categories()->attach($category->id);
                    $product->brands()->attach(Brand::firstOrCreate(['name' => $group['brand']])->id);
                    $rows = [];
                    foreach ([$item['color'], $item['color'] === 'سبز' ? 'مشکی' : 'سبز'] as $c => $name) {
                        $color = Color::firstOrCreate(['name' => $name], ['code' => self::COLORS[$name]]);
                        foreach ($sizes as $n => $title) {
                            $rows[] = [
                                'size_id' => Size::firstOrCreate(['title' => $title])->id,
                                'color_id' => $color->id, 'material_id' => $material->id,
                                'price' => $group['base'] + $i * 280000 + $c * 85000 + $n * 50000,
                                'quantity' => $c === 1 && $n === 1 ? 0 : 3 + $i + $n,
                                'type' => ['percentage', 'fixed', 'percentage', null, null][$i],
                                'amount' => [20, 450000, 15, null, null][$i],
                            ];
                        }
                    }
                    $variants->sync($product, ['variants' => $rows]);
                }
            }
            if ($created) {
                $products->refreshStock($created);
            }
            $this->command?->info(count($created).' محصول جدید ثبت شد.');
        });
    }

    private function category(string $name, string $file, ?int $parent = null): Category
    {
        $category = Category::firstOrCreate(['name' => $name], ['parent_id' => $parent]);
        if (! $category->image) {
            $category->update(['image' => 'images/demo/fashion/'.$file]);
        }

        return $category;
    }
}
