<?php

namespace Modules\Order\Database\Seeders;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Auth\Database\Seeders\DemoBuyerSeeder;
use Modules\Discount\Models\Discount;
use Modules\Order\Models\Order;
use Modules\Order\Services\InvoiceNumber;
use Modules\Product\Services\Pricing;
use Modules\Property\Models\Property;
use Modules\Shop\Models\Shop;

class DemoOrderHistorySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing') || config('installations.mode') !== 'store' || ! config('panel.commerce')) {
            return;
        }

        $variants = Property::with(['products', 'color', 'size', 'material', 'weight'])
            ->where('active', true)->whereHas('products', fn ($q) => $q->where('status', true)
                ->whereNull('deleted_at')->where('code', 'like', 'DEMO-%'))
            ->orderBy('id')->get();
        if ($variants->isEmpty()) {
            return;
        }

        $seller = Shop::first()?->only(['name', 'email', 'telephone', 'address', 'city', 'province', 'codepost']) ?? [];
        $today = CarbonImmutable::today('Asia/Tehran');

        foreach (DemoBuyerSeeder::buyers(DemoBuyerSeeder::TOTAL) as $buyer) {
            $buyerNumber = (int) substr($buyer->username, -2);
            $target = ($buyerNumber - 1) % 20 + 1;
            DB::transaction(function () use ($buyer, $buyerNumber, $target, $variants, $seller, $today) {
                User::whereKey($buyer->id)->lockForUpdate()->firstOrFail();
                $existing = Order::where('user_id', $buyer->id)->where('status', 'paid')->count();
                for ($sequence = 1; $existing < $target && $sequence <= $target; $sequence++) {
                    $key = sprintf('883df50a-c888-44aa-9111-%06d%06d', $buyerNumber, $sequence);
                    if (Order::where('user_id', $buyer->id)->where('request_key', $key)->exists()) {
                        continue;
                    }
                    $placed = $today->subDays(1 + intdiv($sequence - 1, 2) * 3 + $buyerNumber % 5)
                        ->addHours(9 + $sequence % 7)->addMinutes($buyerNumber % 30)->utc();
                    $paid = $placed->addMinutes(3 + $sequence % 10);
                    $lines = [];
                    $subtotal = $afterItems = 0;
                    $lineCount = min($variants->count(), 1 + ($buyerNumber + $sequence) % 4);
                    for ($i = 0; $i < $lineCount; $i++) {
                        $stock = $variants[($buyerNumber * 11 + $sequence * 7 + $i) % $variants->count()];
                        $quantity = 1 + ($buyerNumber + $i + $sequence) % 3;
                        $price = (int) round($stock->price);
                        $unit = Pricing::unit($stock, null);
                        $subtotal += $quantity * $price;
                        $afterItems += $quantity * $unit;
                        $lines[] = [
                            'product_id' => $stock->product_id, 'property_id' => $stock->id, 'quantity' => $quantity,
                            'snapshot' => [
                                'name' => $stock->products->name, 'code' => $stock->products->code,
                                'color' => $stock->color?->name, 'size' => $stock->size?->title,
                                'material' => $stock->material?->title, 'weight' => $stock->weight?->title,
                                'product_id' => $stock->product_id, 'property_id' => $stock->id,
                                'quantity' => $quantity, 'unit_price' => $price, 'unit_payable' => $unit,
                                'line_total' => $unit * $quantity,
                            ],
                        ];
                    }
                    if ($afterItems < 1) {
                        continue;
                    }
                    $couponCode = match (($buyerNumber + $sequence) % 11) {
                        1 => 'DEMO10', 5 => 'DEMO50000', default => null,
                    };
                    $coupon = $couponCode ? Discount::where('name', $couponCode)->lockForUpdate()->first() : null;
                    if ($coupon && ($coupon->minimum_purchase > $afterItems ||
                        ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit))) {
                        $coupon = null;
                    }
                    $discount = $coupon ? min($afterItems - 1, Pricing::discount($afterItems, $coupon->type, $coupon->amount)) : 0;
                    $total = $afterItems - $discount;
                    $order = Order::create([
                        'number' => (string) Str::uuid(), 'request_key' => $key, 'user_id' => $buyer->id,
                        'status' => 'paid', 'invoice_number' => InvoiceNumber::next(),
                        'buyer' => $buyer->only(['id', 'username', 'lastname', 'email', 'mobile', 'country', 'province', 'city', 'address', 'codepost']),
                        'seller' => $seller, 'coupon_id' => $coupon?->id, 'coupon' => $coupon?->only(['id', 'name', 'type', 'amount', 'conditions']),
                        'subtotal' => $subtotal, 'item_discount' => $subtotal - $afterItems,
                        'coupon_discount' => $discount, 'total' => $total,
                        'created_at' => $placed, 'updated_at' => $paid, 'paid_at' => $paid,
                    ]);
                    $order->lines()->createMany($lines);
                    $order->receipts()->create([
                        'reference' => sprintf('DEMO-HISTORY-%02d-%02d', $buyerNumber, $sequence), 'amount' => $total,
                        'outcome' => 'paid', 'created_at' => $paid, 'updated_at' => $paid,
                    ]);
                    $coupon?->increment('used_count');
                    $existing++;
                }
            });
        }
    }
}
