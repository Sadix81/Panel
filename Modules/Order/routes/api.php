<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Order\Http\Controllers\OrdersController;
use Modules\Order\Models\Order;

Route::prefix('v1')->middleware(['auth:api', 'throttle:60,1,panel'])->group(function () {
    Route::get('notifications', [OrdersController::class, 'notices']);
    if (! config('panel.commerce') || config('installations.mode') === 'central') {
        return;
    }
    Route::get('admin/reports/sales', fn () => ['paid_orders' => Order::where('status', 'paid')->count(),
        'sales_rials' => (string) Order::where('status', 'paid')->sum('total')])->can('reports.sales');
    Route::get('me/orders', fn (Request $r) => Order::where('user_id', $r->user()->id)->with('lines')->latest('id')->paginate(25));
    Route::post('orders/{order}/payment-check', [OrdersController::class, 'check'])->middleware('throttle:10,1,checkout');
    Route::post('orders', [OrdersController::class, 'checkout'])->middleware('throttle:10,1,submission');
    Route::get('orders/{order}', [OrdersController::class, 'show']);
    Route::post('orders/{order}/cancel', [OrdersController::class, 'cancel']);
    Route::get('admin/orders', [OrdersController::class, 'orders'])->can('orders.view');
    Route::get('admin/buyers', [OrdersController::class, 'buyers'])->can('orders.view');
    Route::get('admin/users/{user}/orders', [OrdersController::class, 'orders'])->can('orders.view');
    Route::get('admin/users/{user}/coupon-usage', [OrdersController::class, 'couponUsage'])->can('reports.sales');
});
