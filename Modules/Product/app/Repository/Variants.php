<?php

namespace Modules\Product\Repository;

use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Modules\Product\Models\Product;
use Modules\Product\Services\Pricing;
use Modules\Promotion\Models\Promotion;
use Modules\Property\Models\Property;
use Modules\Weight\Repository\WeightRepository;

class Variants
{
    public const AXES = ['color_id', 'size_id', 'material_id', 'weight_id'];

    public function __construct(private WeightRepository $weights) {}

    private function key(array $row): string
    {
        return implode(':', array_map(fn ($axis) => (int) ($row[$axis] ?? 0), self::AXES));
    }

    public function sync(Product $product, array $data): void
    {
        $rows = $data['variants'] ?? $this->legacyRows($data);
        $existing = Property::where('product_id', $product->id)->orderByDesc('active')->orderBy('id')->lockForUpdate()->get();
        $categoryId = $product->categories()->orderBy('categories.id')->value('categories.id');
        $kept = [];
        $keys = [];
        $campaign = Promotion::scheduled()->first();
        foreach ($rows as $row) {
            if (isset($row['weight_amount'])) {
                if (! isset($row['weight_unit_id'])) {
                    throw ValidationException::withMessages(['variants' => 'واحد وزن را مشخص کنید.']);
                }
                $row['weight_id'] = $this->weights->resolveAmount($row['weight_unit_id'], $row['weight_amount'])->id;
            }
            $key = $this->key($row);
            if (isset($keys[$key])) {
                throw ValidationException::withMessages(['variants' => 'ترکیب ویژگی تکراری است.']);
            }
            $keys[$key] = true;
            $variant = isset($row['id']) ? $existing->find($row['id'])
                : $existing->first(fn ($item) => $this->key($item->getAttributes()) === $key);
            if (isset($row['id']) && (! $variant || $this->key($variant->getAttributes()) !== $key)) {
                throw ValidationException::withMessages(['variants' => 'برای ترکیب جدید، شناسه تنوع قبلی را ارسال نکنید.']);
            }
            $type = $row['type'] ?? null;
            $amount = $row['amount'] ?? null;
            if (($type === 'percentage' && $amount >= 100) || ($type === 'fixed' && ($amount >= $row['price'] || floor($amount) != $amount))
                || ($campaign?->type === 'fixed' && $campaign->amount >= $row['price'])) {
                throw ValidationException::withMessages(['amount' => 'تخفیف برای این قیمت معتبر نیست.']);
            }
            $variant ??= new Property;
            $variant->fill([...array_fill_keys(self::AXES, null), ...Arr::only($row, self::AXES),
                'category_id' => $categoryId,
                'product_id' => $product->id, 'price' => $row['price'], 'quantity' => $row['quantity'],
                'type' => $type, 'amount' => $amount, 'active' => true,
                'discounted_price' => $type ? $row['price'] - Pricing::discount($row['price'], $type, $amount) : null,
            ])->save();
            $kept[] = $variant->id;
        }
        Property::where('product_id', $product->id)->whereNotIn('id', $kept)->update(['active' => false]);
    }

    private function legacyRows(array $data): array
    {
        if (! isset($data['price'], $data['quantity'])) {
            throw ValidationException::withMessages(['variants' => 'قیمت و تعداد یا فهرست کامل تنوع‌ها لازم است.']);
        }
        $rows = [Arr::only($data, ['price', 'quantity', 'amount', 'type'])];
        foreach (self::AXES as $axis) {
            $values = $data[$axis] ?? [null];
            if (count($rows) * count($values) > 500) {
                throw ValidationException::withMessages(['variants' => 'حداکثر ۵۰۰ تنوع مجاز است.']);
            }
            $next = [];
            foreach ($rows as $row) {
                foreach ($values as $value) {
                    $next[] = [...$row, $axis => $value];
                }
            }
            $rows = $next;
        }

        return $rows;
    }
}
