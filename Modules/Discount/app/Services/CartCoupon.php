<?php

namespace Modules\Discount\Services;

use Illuminate\Validation\ValidationException;
use Modules\Discount\Models\Discount;
use Modules\Product\Services\Pricing;

class CartCoupon
{
    public static function describe(?Discount $coupon, int $subtotal): ?array
    {
        if (! $coupon) {
            return null;
        }
        $eligible = $coupon->status && (! $coupon->start_date || ! now()->lt($coupon->start_date))
            && (! $coupon->end_date || ! now()->gt($coupon->end_date)) && $subtotal >= $coupon->minimum_purchase
            && ($coupon->usage_limit === null || $coupon->used_count < $coupon->usage_limit);

        return [...$coupon->only(['id', 'name', 'type', 'amount', 'conditions']), 'eligible' => (bool) $eligible,
            'saved_rials' => $eligible ? Pricing::discount($subtotal, $coupon->type, $coupon->amount) : 0];
    }

    public static function requireEligible(?array $coupon): void
    {
        if ($coupon !== null && ! $coupon['eligible']) {
            throw ValidationException::withMessages(['coupon_id' => 'این کوپن در حال حاضر قابل استفاده نیست.']);
        }
    }
}
