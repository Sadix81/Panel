<?php

namespace Modules\Product\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Product\Models\Product;
use Modules\Property\Models\Property;

class ProductPriceIncrease
{
    public function apply(array $ids, string $type, string|int|float $amount): array
    {
        $ids = array_unique(array_map('intval', $ids));
        sort($ids);

        return DB::transaction(function () use ($ids, $type, $amount) {
            $products = Product::whereIntegerInRaw('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
            if ($products->count() !== count($ids)) {
                throw ValidationException::withMessages(['product_ids' => 'یکی از محصولات دیگر موجود نیست. فهرست را تازه کنید.']);
            }

            $changed = [];
            $count = 0;
            Property::whereIntegerInRaw('product_id', $ids)->where('active', true)
                ->lockForUpdate()->chunkById(250, function ($variants) use ($type, $amount, &$changed, &$count) {
                    $rows = [];
                    foreach ($variants as $variant) {
                        $price = $this->newPrice((int) $variant->price, $type, $amount);
                        $variant->price = $price;
                        $variant->discounted_price = $variant->type
                            ? $price - Pricing::discount($price, $variant->type, $variant->amount)
                            : null;
                        $variant->updated_at = now();
                        $rows[] = $variant->getAttributes();
                        $changed[$variant->product_id] = true;
                        $count++;
                    }
                    DB::table('properties')->upsert($rows, ['id'], ['price', 'discounted_price', 'updated_at']);
                });
            if (count($changed) !== count($ids)) {
                throw ValidationException::withMessages(['product_ids' => 'محصول بدون تنوع فعال در انتخاب‌ها وجود دارد.']);
            }
            Product::whereIntegerInRaw('id', $ids)->update(['updated_at' => now()]);

            return ['products' => count($ids), 'variants' => $count];
        }, 3);
    }

    private function newPrice(int $base, string $type, string|int|float $amount): int
    {
        $remaining = Pricing::MAX_PRICE - $base;
        if ($type === 'percentage') {
            $bps = (int) round($amount * 100);
            // Check the ceiling before multiplication, even for increases over 100%.
            $delta = $bps > intdiv($remaining * 10000 + 4999, max(1, $base))
                ? $remaining + 1 : intdiv($base * $bps + 5000, 10000);
        } else {
            $delta = (int) $amount;
        }

        if ($delta > $remaining || $delta < 1) {
            throw ValidationException::withMessages(['amount' => 'افزایش هر تنوع باید حداقل یک ریال و قیمت جدید حداکثر ۹۹ میلیارد ریال باشد.']);
        }

        return $base + $delta;
    }
}
