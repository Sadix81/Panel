<?php

namespace Modules\Product\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Category\Models\Category;
use Modules\Color\Models\Color;
use Modules\Material\Models\Material;
use Modules\Product\Models\Product;
use Modules\Product\Repository\ProductRepository;
use Modules\Product\Repository\Variants;
use Modules\Size\Models\Size;
use Modules\Weight\Models\Weight;

class ProductDatabaseSeeder extends Seeder
{
    public function run(Variants $variants, ProductRepository $products): void
    {
        $samples = [
            'DEMO-JEANS' => [
                'name' => 'شلوار جین آبی',
                'category' => 'شلوار',
                'material' => 'جین',
                'variants' => [
                    ['color' => 'blue', 'size' => 'L', 'weight' => '۵۰۰ گرم', 'price' => 4800000, 'quantity' => 8],
                    ['color' => 'blue', 'size' => 'XL', 'weight' => '۵۰۰ گرم', 'price' => 5100000, 'quantity' => 5],
                ],
            ],
            'DEMO-TSHIRT' => [
                'name' => 'تی‌شرت نخی',
                'category' => 'تی‌شرت',
                'material' => 'پنبه',
                'variants' => [
                    ['color' => 'white', 'size' => 'M', 'weight' => '۲۵۰ گرم', 'price' => 2200000, 'quantity' => 15],
                    ['color' => 'black', 'size' => 'L', 'weight' => '۲۵۰ گرم', 'price' => 2500000, 'quantity' => 10],
                ],
            ],
            'DEMO-CHINOS' => [
                'name' => 'شلوار کتان',
                'category' => 'شلوار',
                'material' => 'کتان',
                'variants' => [
                    ['color' => 'black', 'size' => 'M', 'weight' => '۵۰۰ گرم', 'price' => 3900000, 'quantity' => 6],
                    ['color' => 'white', 'size' => 'L', 'weight' => '۷۵۰ گرم', 'price' => 4300000, 'quantity' => 4],
                ],
            ],
        ];

        $styles = ['شلوار راسته', 'تی‌شرت یقه‌گرد', 'شلوار آزاد', 'تی‌شرت آستین‌بلند', 'شلوار کلاسیک'];
        $materials = ['کتان', 'پنبه', 'جین'];
        $colors = ['black', 'white', 'blue'];
        for ($number = 4; $number <= 40; $number++) {
            $style = ($number - 4) % count($styles);
            $color = $number % count($colors);
            $samples[sprintf('DEMO-%03d', $number)] = [
                'name' => $styles[$style].' مدل '.$number,
                'category' => $style % 2 ? 'تی‌شرت' : 'شلوار',
                'material' => $materials[$number % count($materials)],
                'variants' => [
                    ['color' => $colors[$color], 'size' => 'M', 'weight' => '۲۵۰ گرم',
                        'price' => 1800000 + 75000 * $number, 'quantity' => $number % 7 === 0 ? 0 : 6 + $number % 10],
                    ['color' => $colors[($color + 1) % count($colors)], 'size' => 'L', 'weight' => '۵۰۰ گرم',
                        'price' => 2050000 + 75000 * $number, 'quantity' => $number % 7 === 0 ? 0 : 4 + $number % 8],
                ],
            ];
        }

        foreach ($samples as $code => $sample) {
            DB::transaction(function () use ($code, $sample, $variants, $products) {
                $product = Product::withTrashed()->firstOrCreate(['code' => $code], [
                    'name' => $sample['name'],
                    'status' => true,
                ]);

                if (! $product->wasRecentlyCreated) {
                    return;
                }

                $category = Category::where('name', $sample['category'])
                    ->whereHas('parent', fn ($query) => $query->where('name', 'پوشاک')->whereNull('parent_id'))
                    ->firstOrFail();
                $material = Material::where('title', $sample['material'])->firstOrFail();

                $product->categories()->attach($category->id);
                $variants->sync($product, [
                    'variants' => array_map(fn ($row) => [
                        'color_id' => Color::where('name', $row['color'])->firstOrFail()->id,
                        'size_id' => Size::where('title', $row['size'])->firstOrFail()->id,
                        'material_id' => $material->id,
                        'weight_id' => Weight::where('title', $row['weight'])->firstOrFail()->id,
                        'price' => $row['price'],
                        'quantity' => $row['quantity'],
                    ], $sample['variants']),
                ]);
                $products->refreshStock([$product->id]);
            });
        }
    }
}
