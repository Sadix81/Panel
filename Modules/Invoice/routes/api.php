<?php

use Illuminate\Support\Facades\Route;
use Modules\Invoice\Http\Controllers\InvoiceController;

Route::prefix('v1')->middleware(['auth:api', 'throttle:60,1,panel'])->group(function () {
    Route::get('orders/{order}/invoice.pdf', InvoiceController::class)->middleware('throttle:15,1,detail');
    Route::get('admin/orders/{order}/day-invoices.pdf', [InvoiceController::class, 'day'])
        ->middleware('throttle:15,1,detail')->can('orders.view')->can('invoices.view');
});
