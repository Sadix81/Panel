<?php

namespace Modules\Category\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Category\Models\Category;
use Modules\Product\Models\Product;

class FashionTreeSeeder extends Seeder
{
    // Each group contains the numbered photographs in the fashion seed catalog.
    private const BRANCHES = [
        'tee' => ['تی‌شرت ساده' => [1, 4], 'تی‌شرت طرح‌دار' => [2, 3, 5]],
        'jacket' => ['کاپشن پفی' => [1, 2, 5], 'کاپشن روزمره' => [3, 4]],
        'long' => ['آستین‌بلند طرح‌دار' => [1, 4, 5], 'آستین‌بلند مینیمال' => [2, 3]],
        'blouse' => ['بلوز مجلسی' => [1, 4], 'بلوز روزمره' => [2, 3, 5]],
        'pullover' => ['بافت زمستانی' => [1, 4, 5], 'بافت کلاسیک' => [2, 3]],
        'pants' => ['شلوار جذب و راسته' => [5, 1, 3], 'شلوار راحتی' => [2, 4]],
        'shoe' => ['کفش ورزشی' => [1, 3, 4], 'کتانی روزمره' => [2, 5]],
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing') || config('installations.mode') !== 'store') {
            return;
        }

        $groups = json_decode(file_get_contents(__DIR__.'/../../../Product/database/seeders/data/fashion.json'), true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($groups) {
            Category::where('name', 'پوشاک')->whereNull('parent_id')->where('image', 'images/demo/fashion/tee-1.jpg')
                ->update(['image' => 'images/demo/fashion/jacket-1.jpg']);
            Category::where('name', 'شلوار جذب و راسته')->where('image', 'images/demo/fashion/pants-1.jpg')
                ->update(['image' => 'images/demo/fashion/pants-5.jpg']);
            foreach ($groups as $group) {
                $parent = Category::where('name', $group['category'])->first();
                if (! $parent) {
                    continue;
                }
                foreach (self::BRANCHES[$group['slug']] as $name => $numbers) {
                    foreach ($numbers as $number) {
                        $product = Product::where('code', sprintf('STYLE-%s-%02d', strtoupper($group['slug']), $number))->first();
                        if (! $product || ! $product->thumbnail) {
                            continue;
                        }
                        $branch = $this->child($parent, $name, $product->thumbnail);
                        if (! $branch) {
                            continue;
                        }
                        $leaf = $this->child($branch, $group['items'][$number - 1]['name'], $product->thumbnail);
                        if ($leaf) {
                            $product->categories()->syncWithoutDetaching([$leaf->id]);
                        }
                    }
                }
            }

            // Link existing demos to their cuts without detaching any of the store's own categories.
            $ids = Category::pluck('id', 'name');
            foreach (Product::where('code', 'like', 'DEMO-%')->where('thumbnail', 'like', 'images/demo/fashion/%')->get() as $product) {
                $type = match (true) {
                    str_contains($product->name, 'آستین‌بلند') => in_array(basename($product->thumbnail), ['long-2.jpg', 'long-3.jpg'])
                        ? 'آستین‌بلند مینیمال' : 'آستین‌بلند طرح‌دار',
                    str_contains($product->name, 'تی‌شرت') => in_array(basename($product->thumbnail), ['tee-1.jpg', 'tee-4.jpg'])
                        ? 'تی‌شرت ساده' : 'تی‌شرت طرح‌دار',
                    str_contains($product->name, 'آزاد') => 'شلوار راحتی',
                    str_contains($product->name, 'شلوار') => 'شلوار جذب و راسته',
                    default => null,
                };
                if ($type && isset($ids[$type])) {
                    $product->categories()->syncWithoutDetaching([$ids[$type]]);
                }
            }
        });
    }

    private function child(Category $parent, string $name, string $path): ?Category
    {
        $category = Category::firstOrCreate(['name' => $name], ['parent_id' => $parent->id, 'image' => $path]);
        return $category->parent_id == $parent->id ? $category : null;
    }
}
