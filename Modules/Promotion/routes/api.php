<?php

use Illuminate\Support\Facades\Route;
use Modules\Promotion\Http\Controllers\PromotionController;

Route::prefix('/v1/promotion')->middleware('auth:api')->group(function () {
    Route::get('/discount/all/products/price', [PromotionController::class, 'show'])->can('discounts.manage');
    Route::put('/discount/all/products/price', [PromotionController::class, 'allprductsdiscount'])->can('discounts.manage');
});
