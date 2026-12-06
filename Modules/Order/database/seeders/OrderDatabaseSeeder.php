<?php

namespace Modules\Order\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Database\Seeders\DemoBuyerSeeder;
use Modules\Cart\Models\Cart;
use Modules\Cart\Repository\Cart\CartRepository;
use Modules\Discount\Models\Discount;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderService;
use Modules\Product\Models\Product;

class OrderDatabaseSeeder extends Seeder
{
    public const PAID_ORDERS = [
        'demo-buyer-01' => 'e1befcab-4412-4116-8fc6-88a600000001',
        'demo-buyer-02' => 'e1befcab-4412-4116-8fc6-88a600000002',
    ];

    public function run(OrderService $orders, CartRepository $carts): void
    {
        $cases = [
            'demo-buyer-01' => [self::PAID_ORDERS['demo-buyer-01'], ['DEMO-JEANS', 'DEMO-006'], 'DEMO10', false],
            'demo-buyer-02' => [self::PAID_ORDERS['demo-buyer-02'], ['DEMO-TSHIRT', 'DEMO-008'], 'DEMO50000', false],
            'demo-buyer-03' => ['e1befcab-4412-4116-8fc6-88a600000003', ['DEMO-CHINOS', 'DEMO-009'], null, false],
            'demo-buyer-04' => ['e1befcab-4412-4116-8fc6-88a600000004', ['DEMO-004', 'DEMO-010'], null, true],
            'demo-buyer-05' => [null, ['DEMO-005', 'DEMO-011'], null, false],
        ];

        foreach (DemoBuyerSeeder::buyers() as $buyer) {
            [$key, $codes, $coupon, $cancel] = $cases[$buyer->username];

            DB::transaction(function () use ($buyer, $key, $codes, $coupon, $cancel, $orders, $carts) {
                if ($key && Order::where('user_id', $buyer->id)->where('request_key', $key)->exists()) {
                    return;
                }
                $available = fn ($variants) => $variants->where('quantity', '>', 0);
                $products = Product::whereIn('code', $codes)->where('status', true)
                    ->with(['properties' => fn ($variants) => $available($variants)->orderBy('id')])->get()->keyBy('code');
                $variant = $products->get($codes[0])?->properties->first() ?? $products->get($codes[1])?->properties->first();
                if (! $variant) {
                    return;
                }
                $cart = Cart::firstOrCreate(['user_id' => $buyer->id]);
                if (! $cart->wasRecentlyCreated) {
                    return;
                }
                $cart->cartItems()->create(['product_id' => $variant->product_id, 'property_id' => $variant->id, 'quantity' => 1]);
                $cart->update(Arr::only($carts->quote($cart), ['total_price', 'discounted_price', 'final_price']));

                if ($key) {
                    $couponId = $coupon ? Discount::where('name', $coupon)->value('id') : null;
                    $order = $orders->checkout($buyer, $key, $couponId);
                    if ($cancel) {
                        $orders->cancel($order);
                    }
                }
            });
        }
    }
}
