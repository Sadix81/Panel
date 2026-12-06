<?php

namespace Modules\Order\Services;

use Illuminate\Support\Facades\DB;

class PanelNotice
{
    public static function send(string $event, array $details, ?int $order = null, ?int $user = null): void
    {
        self::record($user ? 'customer' : 'finance', $event, $details, $order, $user);
    }

    public static function forGuestCart(int $cart, array $details): void
    {
        self::record('cart', 'stock.unavailable', ['cart_id' => $cart, ...$details], null, null);
    }

    public static function guestCartNotices(int $cart)
    {
        return DB::table('panel_notices')->where('audience', 'cart')->where('details->cart_id', $cart)
            ->latest('id')->limit(25)->get(['id', 'details', 'created_at'])->map(fn ($notice) => [
                'id' => $notice->id, 'message' => json_decode($notice->details, true, flags: JSON_THROW_ON_ERROR)['message'],
                'created_at' => $notice->created_at,
            ]);
    }

    private static function record(string $audience, string $event, array $details, ?int $order, ?int $user): void
    {
        DB::table('panel_notices')->insert(['audience' => $audience, 'user_id' => $user,
            'event' => $event, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'order_id' => $order,
            'created_at' => now(), 'updated_at' => now()]);
    }
}
