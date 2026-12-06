<?php

namespace Modules\Payment\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Auth\Database\Seeders\DemoBuyerSeeder;
use Modules\Order\Database\Seeders\OrderDatabaseSeeder;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderService;
use Modules\Payment\Services\VerifiedPayment;
use Modules\Product\Repository\ProductRepository;

class PaymentDatabaseSeeder extends Seeder
{
    public function run(OrderService $orders, ProductRepository $products): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        foreach (DemoBuyerSeeder::buyers() as $buyer) {
            $key = OrderDatabaseSeeder::PAID_ORDERS[$buyer->username] ?? null;
            $order = $key ? Order::where('user_id', $buyer->id)->where('request_key', $key)->where('status', 'pending')->first() : null;
            if ($order) {
                $paid = $orders->settle($order, new VerifiedPayment($order->number, 'DEMO-RECEIPT-'.$buyer->username, (int) $order->total));
                if ($paid->status === 'paid') {
                    $products->refreshStock($paid->lines()->pluck('product_id')->unique()->all());
                }
            }
        }
    }
}
