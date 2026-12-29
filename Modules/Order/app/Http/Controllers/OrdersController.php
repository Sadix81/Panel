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
        $province = $request->input('delivery.province');
        $locations = $request->has('delivery') ? \Modules\Shop\Services\IranLocations::all() : [];
        $data = $request->validate(['request_key' => 'required|uuid', 'coupon_id' => 'nullable|integer|exists:discounts,id',
            'delivery' => 'sometimes|required|array:province,city,address,codepost,mobile',
            'delivery.province' => ['required_with:delivery', 'string', \Illuminate\Validation\Rule::in(array_keys($locations))],
            'delivery.city' => ['required_with:delivery', 'string', \Illuminate\Validation\Rule::in(is_string($province) ? ($locations[$province] ?? []) : [])],
            'delivery.address' => 'required_with:delivery|string|max:1000', 'delivery.codepost' => 'required_with:delivery|digits:10',
            'delivery.mobile' => ['required_with:delivery', 'regex:/^09[0-9]{9}$/'],
        ]);
        $order = $service->checkout($request->user(), $data['request_key'], $data['coupon_id'] ?? null, $data['delivery'] ?? []);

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

    public function day(Request $request, Order $order): array
    {
        $canInvoice = $request->user()->can('invoices.view');
        $orders = $order->samePurchaseDay()->with('lines', 'receipts')->get();
        if ($canInvoice) {
            $orders->each->append('invoice_number_display');
        }

        return [
            'date' => explode(' ', \App\Support\PersianDate::display($order->purchaseDay()))[0],
            'orders' => $orders,
            'paid_total' => (string) $orders->where('status', 'paid')->sum('total'),
        ];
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

    private function filteredOrders(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $filters = $request->validate(['status' => 'nullable|in:pending,paid,cancelled,payment_review']);
        $query = Order::query()->when($filters['status'] ?? null, fn ($q, $status) => $q->where('orders.status', $status));
        PanelList::dates($query, $request, 'orders.created_at');

        return $query;
    }

    public function orders(Request $request, ?User $user = null)
    {
        $filters = $request->validate(['exclude' => 'nullable|integer|min:1', 'timeline' => 'nullable|boolean']);
        $query = $this->filteredOrders($request)->with('lines', 'receipts')
            ->when($user?->exists, fn ($q) => $q->where('user_id', $user->id))
            ->when($filters['exclude'] ?? null, fn ($q, $id) => $q->whereKeyNot($id));

        return $query->when($request->boolean('timeline'), fn ($history) => $history->orderByRaw('COALESCE(paid_at, created_at) DESC'),
            fn ($orders) => $orders->latest('created_at'))->orderByDesc('id')->paginate(PanelList::limit($request));
    }

    public function buyer(User $user): array
    {
        return $user->only(['id', 'username', 'lastname', 'email', 'mobile', 'country', 'province', 'city', 'address', 'codepost', 'created_at']);
    }

    public function buyerSales(Request $request, User $user): array
    {
        abort_unless(Order::where('user_id', $user->id)->exists(), 404);
        $request->merge(['timeline' => true]);

        $orders = $this->orders($request, $user);
        if ($request->user()->can('invoices.view')) {
            $orders->through(fn (Order $order) => $order->append('invoice_number_display'));
        }

        return ['buyer' => $this->buyer($user), 'orders' => $orders];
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
        $sales = $this->filteredOrders($request)
            ->selectRaw("COUNT(CASE WHEN orders.status = 'paid' THEN 1 END) as paid_orders")
            ->selectRaw("COUNT(CASE WHEN orders.status = 'pending' THEN 1 END) as pending_orders")
            ->selectRaw("COUNT(CASE WHEN orders.status = 'cancelled' THEN 1 END) as cancelled_orders")
            ->selectRaw("COUNT(CASE WHEN orders.status = 'payment_review' THEN 1 END) as review_orders")
            ->selectRaw("COALESCE(SUM(CASE WHEN orders.status = 'paid' THEN orders.total ELSE 0 END), 0) as sales_rials");
        $totals = (clone $sales)->toBase()->first();
        $byBuyer = $sales->join('users', 'users.id', '=', 'orders.user_id')->addSelect('users.id', 'users.username', 'users.lastname')
            ->groupBy('users.id', 'users.username', 'users.lastname')->orderByDesc('sales_rials')->orderBy('users.id')
            ->paginate(PanelList::limit($request))->withQueryString();

        return [
            'paid_orders' => (int) $totals->paid_orders,
            'sales_rials' => (string) $totals->sales_rials,
            'pending_orders' => (int) $totals->pending_orders,
            'cancelled_orders' => (int) $totals->cancelled_orders,
            'review_orders' => (int) $totals->review_orders,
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
