<?php

use Illuminate\Support\Facades\Route;
use Modules\Cart\Http\Controllers\CartController;

Route::prefix('/v1/cart/')->middleware('throttle:60,1')->group(function () {
    Route::post('/create', [CartController::class, 'create_cart'])->middleware('auth:api');
    Route::post('/merge', [CartController::class, 'mergeGuest'])->middleware('auth:api');
    Route::get('/index', [CartController::class, 'index']);
    Route::post('/add/product', [CartController::class, 'addToCart']);
    Route::put('/update/quantity', [CartController::class, 'updateCartQuantity']);
    Route::delete('/remove/product', [CartController::class, 'removeProduct']);
    Route::put('coupon', [CartController::class, 'applyCoupon']);
    Route::delete('coupon', [CartController::class, 'removeCoupon']);
    Route::delete('/item/clear', [CartController::class, 'clearCart']);
});

Route::prefix('v1')->middleware(['auth:api', 'throttle:60,1,panel'])->group(function () {
    Route::get('admin/users/{user}/cart', [CartController::class, 'cart'])->can('customers.cart');
});
