<?php

use Illuminate\Support\Facades\Route;
use Modules\Discount\Http\Controllers\DiscountController;

Route::prefix('/v1/discount')->middleware('auth:api')->group(function () {
    // Route::resource('/' , DiscountController::class)->parameters([''=>'discount']);
    Route::get('/', [DiscountController::class, 'index'])->can('discounts.manage');
    Route::post('/', [DiscountController::class, 'store'])->can('discounts.manage');
    Route::get('/{discount}', [DiscountController::class, 'show'])->can('discounts.manage');
    Route::put('/{discount}', [DiscountController::class, 'update'])->can('discounts.manage');
    Route::delete('/{discount}', [DiscountController::class, 'destroy'])->can('discounts.manage');
});
