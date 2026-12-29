<?php

namespace Modules\Order\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Cart\Models\Cart;
use Modules\Cart\Repository\Cart\CartRepository;
use Modules\Discount\Models\Discount;
use Modules\Discount\Services\CartCoupon;
use Modules\Order\Events\OrderPaid;
use Modules\Order\Models\Order;
use Modules\Payment\Models\PaymentReceipt;
use Modules\Payment\Services\VerifiedPayment;
use Modules\Payment\Services\VerifiedPaymentFailure;
use Modules\Property\Models\Property;
use Modules\Shop\Models\Shop;

class OrderService
{
    public function __construct(private CartRepository $carts) {}

    public function checkout(User $buyer, string $key, ?int $couponId, array $delivery = []): Order
    {
        return DB::transaction(function () use ($buyer, $key, $couponId, $delivery) {
            User::whereKey($buyer->id)->lockForUpdate()->firstOrFail();
            if ($existing = Order::where('user_id', $buyer->id)->where('request_key', $key)->first()) {
                abort_if($couponId !== null && $existing->coupon_id != $couponId, 409);

                return $existing;
            }
            $cart = Cart::where('user_id', $buyer->id)->lockForUpdate()->firstOrFail();
            $quote = $this->carts->quote($cart, true);
            abort_unless($quote['items'], 422, 'سبد خرید خالی است.');
            abort_if(in_array(false, array_column($quote['items'], 'available'), true), 409, 'موجودی برخی اقلام کافی نیست.');
            $couponId ??= $cart->coupon_id;
            $coupon = $couponId ? Discount::lockForUpdate()->findOrFail($couponId) : null;
            $subtotal = $quote['after_item_discounts'];
            $couponQuote = CartCoupon::describe($coupon, $subtotal);
            CartCoupon::requireEligible($couponQuote);
            $saved = $couponQuote['saved_rials'] ?? 0;
            abort_if($subtotal - $saved < 1, 422, 'مبلغ قابل پرداخت باید مثبت باشد.');
            $order = Order::create([
                'number' => (string) Str::uuid(), 'request_key' => $key, 'user_id' => $buyer->id, 'status' => 'pending',
                'buyer' => [...$buyer->only(['id', 'username', 'lastname', 'email', 'mobile', 'country', 'province', 'city', 'address', 'codepost']),
                    ...($delivery ? ['country' => 'ایران', ...$delivery] : [])],
                'seller' => Shop::first()?->only(['name', 'email', 'telephone', 'address', 'city', 'province', 'codepost']) ?? [],
                'coupon_id' => $coupon?->id, 'coupon' => $coupon?->only(['id', 'name', 'type', 'amount', 'conditions']),
                'subtotal' => $quote['total_price'], 'item_discount' => $quote['discounted_price'],
                'coupon_discount' => $saved, 'total' => $subtotal - $saved,
            ]);
            foreach ($quote['items'] as $line) {
                $order->lines()->create(['product_id' => $line['product_id'], 'property_id' => $line['property_id'],
                    'quantity' => $line['quantity'], 'snapshot' => $line]);
            }

            return $order;
        }, 3);
    }

    public function cancel(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->status === 'cancelled') {
                return;
            }
            abort_unless($order->status === 'pending', 409);
            $order->update(['status' => 'cancelled']);
            PanelNotice::send('order.cancelled', ['buyer' => $order->buyer['username']], $order->id);
        });
    }

    public function cancelUnavailable(array $variantIds, string $name): void
    {
        if ($variantIds === []) {
            return;
        }

        $orders = Order::where('status', 'pending')->whereHas('lines', fn ($lines) => $lines->whereIn('property_id', $variantIds))
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($orders as $order) {
            $order->update(['status' => 'cancelled']);
            $details = ['buyer' => $order->buyer['username'], 'reason' => 'out_of_stock',
                'message' => 'سفارش به دلیل اتمام موجودی «'.$name.'» لغو شد.'];
            PanelNotice::send('order.cancelled', $details, $order->id);
            PanelNotice::send('order.cancelled', $details, $order->id, $order->user_id);
        }
    }

    public function settle(Order $order, VerifiedPayment|VerifiedPaymentFailure $payment): Order
    {
        abort_unless($payment->orderNumber === $order->number && $payment->reference !== '' && strlen($payment->reference) <= 150, 422);

        return DB::transaction(function () use ($order, $payment) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($receipt = PaymentReceipt::where('reference', $payment->reference)->first()) {
                abort_unless($receipt->order_id == $order->id && $receipt->amount == $payment->rials, 409);
                abort_if(($receipt->outcome === 'failed') !== ($payment instanceof VerifiedPaymentFailure), 409);

                return $order;
            }
            if ($payment instanceof VerifiedPaymentFailure) {
                abort_unless($payment->rials === (int) $order->total, 422);
                $order->receipts()->create(['reference' => $payment->reference, 'amount' => $payment->rials, 'outcome' => 'failed']);

                return $order;
            }
            $lines = $order->lines()->orderBy('property_id')->get();
            $variants = Property::whereIn('id', $lines->pluck('property_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $coupon = $order->coupon_id ? Discount::lockForUpdate()->find($order->coupon_id) : null;
            $reason = null;
            if ($payment->rials !== (int) $order->total) {
                $reason = 'amount_mismatch';
            } elseif ($order->status !== 'pending') {
                $reason = 'order_'.$order->status;
            } elseif ($order->coupon_id && (! $coupon || ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit))) {
                $reason = 'coupon_unavailable';
            }
            foreach ($lines as $line) {
                $v = $variants->get($line->property_id);
                if (! $v || ! $v->active || ! $v->products?->status || $v->quantity < $line->quantity) {
                    $reason ??= 'out_of_stock';
                }
            }
            $order->receipts()->create(['reference' => $payment->reference, 'amount' => $payment->rials, 'outcome' => $reason ?? 'paid']);
            if ($reason !== null) {
                if ($order->status !== 'paid') {
                    $order->update(['status' => 'payment_review']);
                }
                $detail = ['reason' => $reason, 'reference' => $payment->reference, 'amount' => $payment->rials];
                PanelNotice::send('payment.review', $detail, $order->id);
                PanelNotice::send('payment.review', $detail, $order->id, $order->user_id);

                return $order;
            }
            $cart = Cart::where('user_id', $order->user_id)->lockForUpdate()->first();
            foreach ($lines as $line) {
                $v = $variants->get($line->property_id);
                $v->decrement('quantity', $line->quantity);
                if ($cart && $item = $cart->cartItems()->where('property_id', $v->id)->first()) {
                    if ($item->quantity <= $line->quantity) {
                        $item->delete();
                    } else {
                        $item->decrement('quantity', $line->quantity);
                    }
                }
                if ((int) $v->quantity === 0) {
                    $this->carts->removeUnavailable([$v->id], $line->product_id, $line->snapshot['name']);

                    continue;
                }
                $affected = DB::table('cart_items')->join('carts', 'carts.id', '=', 'cart_items.cart_id')
                    ->where('cart_items.property_id', $v->id)->where('cart_items.quantity', '>', $v->quantity)
                    ->whereNotNull('carts.user_id')->where('carts.user_id', '!=', $order->user_id)->distinct()->pluck('carts.user_id');
                foreach ($affected as $userId) {
                    PanelNotice::send('stock.unavailable', ['property_id' => $v->id, 'product_id' => $line->product_id, 'name' => $line->snapshot['name'],
                        'available' => $v->quantity, 'message' => 'تعداد درخواستی موجود نیست. تعداد سبد را اصلاح کنید.'], null, $userId);
                }
            }
            if ($cart) {
                if ($cart->coupon_id == $order->coupon_id) {
                    $cart->coupon_id = null;
                }
                $totals = $this->carts->quote($cart);
                $cart->update(\Illuminate\Support\Arr::only($totals, ['total_price', 'discounted_price', 'final_price']));
            }
            if ($coupon) {
                $coupon->update(['used_count' => (int) $coupon->used_count + 1]);
            }
            $order->update(['status' => 'paid', 'paid_at' => now(), 'invoice_number' => InvoiceNumber::next()]);
            PanelNotice::send('order.paid', ['buyer' => $order->buyer['username'], 'total' => $order->total,
                'reference' => $payment->reference, 'invoice_number' => $order->invoice_number], $order->id);

            OrderPaid::dispatch($lines->pluck('product_id')->unique()->values()->all());

            return $order;
        }, 5);
    }
}
