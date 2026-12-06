<?php

use Illuminate\Support\Facades\Route;
use Modules\Shop\Http\Controllers\ShopController;
use Modules\Shop\Services\IranLocations;

Route::prefix('/v1/shop/info/')->middleware('auth:api')->group(function () {
    Route::get('locations', fn () => ['country' => 'ایران', 'provinces' => IranLocations::all()])->can('shop.manage');
    Route::post('/', [ShopController::class, 'store'])->can('shop.manage');
    Route::get('index/', [ShopController::class, 'index'])->can('shop.manage');
    Route::put('update/{shop}', [ShopController::class, 'update'])->can('shop.manage');
});
