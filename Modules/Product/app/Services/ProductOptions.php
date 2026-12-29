<?php

namespace Modules\Product\Services;

use Illuminate\Validation\ValidationException;
use Modules\Brand\Models\Brand;
use Modules\Category\Models\Category;
use Modules\Color\Models\Color;
use Modules\Material\Models\Material;
use Modules\Size\Models\Size;
use Modules\Weight\Models\WeightUnit;

/**
 * One instance per product save. All inserts share the product transaction.
 */
class ProductOptions
{
    private array $ids = [];

    public function resolve(array $data): array
    {
        if (isset($data['category_id']) || isset($data['new_categories'])) {
            $ids = $data['category_id'] ?? [];
            $categories = [];
            foreach ($data['new_categories'] ?? [] as $category) {
                $categories[$this->key($category['name'])] ??= $category;
            }
            foreach ($categories as $category) {
                $ids[] = $this->category($category['name'], $categories);
            }
            $data['category_id'] = array_values(array_unique($ids));
            if (count($data['category_id']) > 50) {
                throw ValidationException::withMessages(['category_id' => 'حداکثر ۵۰ دسته‌بندی انتخاب کنید.']);
            }
        }

        if (isset($data['new_brands'])) {
            $ids = $data['brand_ids'] ?? [];
            foreach ($data['new_brands'] as $value) {
                $name = $this->clean($value);
                $id = $this->find(Brand::class, 'name', $name);
                if ($id === null) {
                    $id = Brand::firstOrCreate(['name' => $name])->id;
                    $this->ids[Brand::class][$this->key($name)] = $id;
                }
                $ids[] = $id;
            }
            $data['brand_ids'] = array_values(array_unique($ids));
            if (count($data['brand_ids']) > 50) {
                throw ValidationException::withMessages(['brand_ids' => 'حداکثر ۵۰ برند انتخاب کنید.']);
            }
        }

        // Acquire locks in the same order regardless of the variant order in the editor.
        foreach (['color' => Color::class, 'size' => Size::class, 'material' => Material::class,
            'weight_unit' => WeightUnit::class] as $axis => $model) {
            foreach ($data['variants'] ?? [] as $index => $row) {
                if (! isset($row[$axis.'_name'])) {
                    continue;
                }
                $column = in_array($axis, ['size', 'material']) ? 'title' : 'name';
                $name = $this->clean($row[$axis.'_name']);
                $id = $this->find($model, $column, $name);
                if ($id === null) {
                    $attributes = [$column => $name];
                    if ($axis === 'color') {
                        $code = $row['color_code'] ?? '';
                        if ($code !== '' && Color::where('code', $code)->exists()) {
                            throw ValidationException::withMessages(['variants' => 'این کد رنگ قبلاً استفاده شده است. رنگ موجود را انتخاب کنید یا کد را خالی بگذارید.']);
                        }
                        $attributes['code'] = $code;
                    }
                    $id = $model::create($attributes)->id;
                    $this->ids[$model][$this->key($name)] = $id;
                }
                $data['variants'][$index][$axis.'_id'] = $id;
            }
        }

        return $data;
    }

    private function category(string $name, array $categories, array $parents = []): int
    {
        $name = $this->clean($name);
        $id = $this->find(Category::class, 'name', $name);
        if ($id !== null) {
            return $id;
        }
        $key = $this->key($name);
        if (isset($parents[$key])) {
            throw ValidationException::withMessages(['new_categories' => 'یک دسته یا زیردستهٔ خودش نمی‌تواند والد آن باشد.']);
        }
        $parents[$key] = true;
        $entry = $categories[$key] ?? [];
        $parent = filled($entry['parent_name'] ?? null)
            ? $this->category($entry['parent_name'], $categories, $parents)
            : ($entry['parent_id'] ?? null);

        return $this->ids[Category::class][$key] = Category::create(['name' => $name, 'parent_id' => $parent])->id;
    }

    private function find(string $model, string $column, string $name): ?int
    {
        // Only load the dictionaries that have new text, once even for many variants.
        if (! isset($this->ids[$model])) {
            $this->ids[$model] = [];
            foreach ($model::orderBy('id')->lockForUpdate()->pluck($column, 'id') as $id => $label) {
                $this->ids[$model][$this->key($label)] ??= $id;
            }
        }

        return $this->ids[$model][$this->key($name)] ?? null;
    }

    private function clean(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', strtr($value, ['ي' => 'ی', 'ك' => 'ک'])));
        if ($value === '') {
            throw ValidationException::withMessages(['variants' => 'نام ویژگی نمی‌تواند خالی باشد.']);
        }

        return $value;
    }

    private function key(string $label): string
    {
        return mb_strtolower($this->clean($label));
    }
}
