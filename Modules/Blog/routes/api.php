<?php

use Illuminate\Support\Facades\Route;
use Modules\Blog\Http\Controllers\BlogController;

Route::prefix('v1/admin/blog')->controller(BlogController::class)
    ->middleware(['auth:api', 'can:content.manage', 'throttle:60,1,blog'])->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('{post}', 'update');
        Route::delete('{post}', 'destroy');
    });

Route::prefix('v1/storefront/blog')->controller(BlogController::class)
    ->middleware('throttle:120,1,storefront')->group(function () {
        Route::get('/', 'published');
        Route::get('{post}', 'show')->whereNumber('post');
    });
