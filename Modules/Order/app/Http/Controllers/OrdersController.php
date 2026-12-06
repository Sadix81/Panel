<?php

namespace Modules\Order\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderService;
use Modules\Payment\Services\PaymentVerifier;
use Modules\Property\Models\Property;

class OrdersController
{
    public function checkout(Request $request, OrderService $service)
    {
        $data = $request->validate(['request_key' => 'required|uuid', 'coupon_id' => 'nullable|integer|exists:discounts,id']);
        $order = $service->checkout($request->user(), $data['request_key'], $data['coupon_id'] ?? null);

        return response()->json($order->load('lines'), $order->wasRecentlyCreated ? 201 : 200);
    }

    public function cancel(Request $request, Order $order, OrderService $service)
    {
        abort_unless($request->user()->id == $order->user_id || $request->user()->can('orders.cancel'), 403);
        $service->cancel($order);

        return response()->noContent();
    }

    public function show(Request $request, Order $order)
    {
        abort_unless($request->user()->id == $order->user_id || $request->user()->can('orders.view'), 403);
        $order->load('lines', 'receipts');
        $unavailable = [];
        if ($order->status === 'pending') {
            $variants = Property::with('products')->whereIn('id', $order->lines->pluck('property_id'))->get()->keyBy('id');
            foreach ($order->lines as $line) {
                $variant = $variants->get($line->property_id);
                $stock = $variant?->active && $variant->products?->status ? (int) $variant->quantity : 0;
                if ($stock < $line->quantity) {
                    $unavailable[] = ['property_id' => $line->property_id, 'name' => $line->snapshot['name'], 'available' => $stock];
                }
            }
        }
        $order->setAttribute('unavailable_items', $unavailable);
        $order->setAttribute('can_pay', $order->status === 'pending' && ! $unavailable);

        return $order;
    }

    public function check(Request $request, Order $order)
    {
        abort_unless($request->user()->id == $order->user_id, 403);
        $detail = $this->show($request, $order);
        if (! $detail->can_pay) {
            return response()->json(['status' => $order->status, 'can_pay' => false, 'unavailable_items' => $detail->unavailable_items,
                'message' => 'ادامه پرداخت ممکن نیست. وضعیت سفارش و موجودی سبد را بررسی کنید.'], 409);
        }

        return ['can_pay' => true, 'gateway_configured' => app()->bound(PaymentVerifier::class)];
    }

    public function orders(Request $request, ?User $user = null)
    {
        $filters = $request->validate(['status' => 'sometimes|in:pending,paid,cancelled,payment_review']);

        return Order::with('lines', 'receipts')->when($user?->exists, fn ($q) => $q->where('user_id', $user->id))
            ->when($filters, fn ($q) => $q->where($filters))->latest('id')->paginate(25);
    }

    public function buyers()
    {
        return User::select('id', 'username', 'lastname', 'email', 'mobile')
            ->selectSub(Order::selectRaw('COUNT(*)')->whereColumn('orders.user_id', 'users.id'), 'orders_count')
            ->selectSub(Order::selectRaw('COALESCE(SUM(total),0)')->whereColumn('orders.user_id', 'users.id')->where('status', 'paid'), 'paid_rials')
            ->where(fn ($users) => $users->whereIn('id', Order::select('user_id'))
                ->orWhereIn('id', DB::table('carts')->join('cart_items', 'cart_items.cart_id', '=', 'carts.id')->select('carts.user_id')))
            ->orderBy('username')->paginate(25);
    }

    public function sales()
    {
        $sales = Order::where('status', 'paid');
        $byBuyer = (clone $sales)->join('users', 'users.id', '=', 'orders.user_id')
            ->select('users.id', 'users.username', 'users.lastname')->selectRaw('COUNT(*) as paid_orders, SUM(orders.total) as sales_rials')
            ->groupBy('users.id', 'users.username', 'users.lastname')->orderByDesc('sales_rials')->orderBy('users.id')->paginate(25);

        return [
            'paid_orders' => (clone $sales)->count(),
            'sales_rials' => (string) $sales->sum('total'),
            'pending_orders' => Order::where('status', 'pending')->count(),
            'cancelled_orders' => Order::where('status', 'cancelled')->count(),
            'by_buyer' => $byBuyer,
        ];
    }

    public function couponUsage(User $user)
    {
        return Order::where('user_id', $user->id)->where('status', 'paid')->whereNotNull('coupon_id')
            ->select('coupon_id', 'coupon->name as coupon_name', 'coupon->type as coupon_type', 'coupon->amount as nominal_amount')
            ->selectRaw('COUNT(*) as purchases, SUM(coupon_discount) as saved_rials')
            ->groupBy('coupon_id', 'coupon->name', 'coupon->type', 'coupon->amount')
            ->orderBy('coupon_id')->paginate(25);
    }

    public function notices(Request $request)
    {
        return DB::table('panel_notices')->where('user_id', $request->user()->id)
            ->when($request->user()->can('reports.sales'), fn ($q) => $q->orWhere('audience', 'finance'))
            ->latest('id')->paginate(25)->through(function ($notice) {
                $notice->details = json_decode($notice->details, true);

                return $notice;
            });
    }
}
