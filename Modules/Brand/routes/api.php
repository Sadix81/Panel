<?php

use Illuminate\Support\Facades\Route;
use Modules\Brand\Http\Controllers\BrandController;

Route::prefix('v1/admin/brands')->controller(BrandController::class)
    ->middleware(['auth:api', 'can:catalog.manage', 'throttle:60,1,brands'])->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('{brand}', 'update');
        Route::delete('{brand}', 'destroy');
    });
