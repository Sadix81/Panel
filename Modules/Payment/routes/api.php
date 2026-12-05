<?php

use Illuminate\Support\Facades\Route;
use Modules\Payment\Http\Controllers\PaymentController;

Route::post('v1/payments/{order:number}/verify', [PaymentController::class, 'verify'])->middleware('throttle:30,1,bank');
