<?php

use Illuminate\Support\Facades\Route;
use Modules\Payment\Http\Controllers\PaymentController;

Route::post('v1/payments/{order:number}/verify', [PaymentController::class, 'verify'])->middleware('throttle:30,1,bank');

if (config('panel.commerce') && config('installations.mode') === 'store') {
    Route::get('v1/admin/payments', [PaymentController::class, 'index'])
        ->middleware(['auth:api', 'throttle:60,1,panel'])->can('payments.view');
}
