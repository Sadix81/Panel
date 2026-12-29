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
    Route::get('admin/reports/sales', [OrdersController::class, 'sales'])->can('reports.sales');
    Route::get('admin/reports/sales/{user}', [OrdersController::class, 'buyerSales'])->can('reports.sales');
    Route::get('admin/invoices', [OrdersController::class, 'invoices'])->can('invoices.view');
    Route::get('admin/invoices/{order}', [OrdersController::class, 'invoice'])->can('invoices.view');
    Route::get('me/orders', fn (Request $r) => Order::where('user_id', $r->user()->id)->with('lines')
        ->latest('created_at')->latest('id')->paginate(\App\Support\PanelList::limit($r)));
    Route::post('orders/{order}/payment-check', [OrdersController::class, 'check'])->middleware('throttle:10,1,checkout');
    Route::post('orders', [OrdersController::class, 'checkout'])->middleware('throttle:10,1,submission');
    Route::get('orders/{order}', [OrdersController::class, 'show']);
    Route::post('orders/{order}/cancel', [OrdersController::class, 'cancel']);
    Route::get('admin/orders', [OrdersController::class, 'orders'])->can('orders.view');
    Route::get('admin/orders/{order}/day', [OrdersController::class, 'day'])->can('orders.view');
    Route::get('admin/buyers', [OrdersController::class, 'buyers'])->can('customers.view');
    Route::get('admin/users/{user}/buyer', [OrdersController::class, 'buyer'])->can('customers.view');
    Route::get('admin/users/{user}/orders', [OrdersController::class, 'orders'])->can('orders.view');
    Route::get('admin/users/{user}/coupon-usage', [OrdersController::class, 'couponUsage'])->can('reports.sales');
});
