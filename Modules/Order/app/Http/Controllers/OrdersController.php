<?php

namespace Modules\Order\Http\Controllers;

use App\Models\User;
use App\Support\PanelList;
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
        $filters = $request->validate(['status' => 'nullable|in:pending,paid,cancelled,payment_review', 'exclude' => 'nullable|integer|min:1', 'timeline' => 'nullable|boolean']);
        $query = Order::with('lines', 'receipts')->when($user?->exists, fn ($q) => $q->where('user_id', $user->id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['exclude'] ?? null, fn ($q, $id) => $q->whereKeyNot($id));
        PanelList::dates($query, $request, 'created_at');

        return $query->when($request->boolean('timeline'), fn ($history) => $history->orderByRaw('COALESCE(paid_at, created_at) DESC'),
            fn ($orders) => $orders->latest('created_at'))->orderByDesc('id')->paginate(PanelList::limit($request));
    }

    public function buyer(User $user): array
    {
        return $user->only(['id', 'username', 'lastname', 'email', 'mobile', 'country', 'province', 'city', 'address', 'codepost', 'created_at']);
    }

    public function buyerSales(Request $request, User $user): array
    {
        $request->merge(['timeline' => true]);

        return ['buyer' => $this->buyer($user), 'orders' => $this->orders($request, $user)];
    }

    public function invoices(Request $request)
    {
        $search = $request->validate(['search' => 'nullable|string|max:120'])['search'] ?? null;
        $digits = strtr($search ?? '', array_combine(
            preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789')
        ));
        $invoiceNumber = filter_var(ltrim(str_replace([',', '٬'], '', $digits), '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $query = Order::with('lines')->where('status', 'paid')
            ->when($search !== null && $search !== '', fn ($orders) => $invoiceNumber !== false
                ? $orders->where('invoice_number', $invoiceNumber)
                : $orders->where(fn ($q) => $q->where('number', 'like', '%'.$search.'%')
                    ->orWhere('buyer->username', 'like', '%'.$search.'%')->orWhere('buyer->lastname', 'like', '%'.$search.'%')));
        PanelList::dates($query, $request, 'paid_at');

        return $query->latest('paid_at')->orderByDesc('id')->paginate(PanelList::limit($request))
            ->through(fn (Order $order) => $order->append('invoice_number_display'));
    }

    public function invoice(Order $order): Order
    {
        abort_unless($order->status === 'paid', 404);

        return $order->load('lines', 'receipts')->append('invoice_number_display');
    }

    public function buyers()
    {
        return User::select('id', 'username', 'lastname', 'email', 'mobile')
            ->selectSub(Order::selectRaw('COUNT(*)')->whereColumn('orders.user_id', 'users.id'), 'orders_count')
            ->selectSub(Order::selectRaw('COALESCE(SUM(total),0)')->whereColumn('orders.user_id', 'users.id')->where('status', 'paid'), 'paid_rials')
            ->where(fn ($users) => $users->whereIn('id', Order::select('user_id'))
                ->orWhereIn('id', DB::table('carts')->join('cart_items', 'cart_items.cart_id', '=', 'carts.id')->select('carts.user_id')))
            ->orderBy('username')->paginate(PanelList::limit());
    }

    public function sales(Request $request)
    {
        $sales = Order::where('status', 'paid');
        $byBuyer = Order::join('users', 'users.id', '=', 'orders.user_id')->select('users.id', 'users.username', 'users.lastname')
            ->selectRaw("SUM(CASE WHEN orders.status = 'paid' THEN 1 ELSE 0 END) as paid_orders")
            ->selectRaw("SUM(CASE WHEN orders.status = 'pending' THEN 1 ELSE 0 END) as pending_orders")
            ->selectRaw("SUM(CASE WHEN orders.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders")
            ->selectRaw("SUM(CASE WHEN orders.status = 'payment_review' THEN 1 ELSE 0 END) as review_orders")
            ->selectRaw("SUM(CASE WHEN orders.status = 'paid' THEN orders.total ELSE 0 END) as sales_rials")
            ->groupBy('users.id', 'users.username', 'users.lastname')->orderByDesc('sales_rials')->orderBy('users.id')
            ->paginate(PanelList::limit($request));

        return [
            'paid_orders' => (clone $sales)->count(),
            'sales_rials' => (string) $sales->sum('total'),
            'pending_orders' => Order::where('status', 'pending')->count(),
            'cancelled_orders' => Order::where('status', 'cancelled')->count(),
            'review_orders' => Order::where('status', 'payment_review')->count(),
            'by_buyer' => $byBuyer,
        ];
    }

    public function couponUsage(User $user)
    {
        return Order::where('user_id', $user->id)->where('status', 'paid')->whereNotNull('coupon_id')
            ->select('coupon_id', 'coupon->name as coupon_name', 'coupon->type as coupon_type', 'coupon->amount as nominal_amount')
            ->selectRaw('COUNT(*) as purchases, SUM(coupon_discount) as saved_rials')
            ->groupBy('coupon_id', 'coupon->name', 'coupon->type', 'coupon->amount')
            ->orderBy('coupon_id')->paginate(PanelList::limit());
    }

    public function notices(Request $request)
    {
        return DB::table('panel_notices')->where('user_id', $request->user()->id)
            ->when($request->user()->can('reports.sales'), fn ($q) => $q->orWhere('audience', 'finance'))
            ->latest('id')->paginate(PanelList::limit($request))->through(function ($notice) {
                $notice->details = json_decode($notice->details, true);

                return $notice;
            });
    }
}
