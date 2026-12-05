<?php

namespace Modules\Product\Services;

use Modules\Promotion\Models\Promotion;
use Modules\Property\Models\Property;

class Pricing
{
    public const MAX_PRICE = 99000000000;

    public static function discount(int $base, ?string $type, $amount): int
    {
        if (! $type || ! $amount) {
            return 0;
        }
        if ($type === 'fixed') {
            return max(0, min($base, (int) round($amount)));
        }
        // Apply percentages in basis points without multiplying a large order total.
        $bps = min(10000, (int) round($amount * 100));

        return intdiv($base, 10000) * $bps + intdiv(($base % 10000) * $bps + 5000, 10000);
    }

    public static function unit(Property $variant, ?Promotion $campaign): int
    {
        $base = (int) round($variant->price);
        if ($campaign) {
            return $base - self::discount($base, $campaign->type, $campaign->amount);
        }

        return $variant->discounted_price === null ? $base : (int) round($variant->discounted_price);
    }
}
