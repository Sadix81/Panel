<?php

use Illuminate\Support\Facades\Route;
use Modules\Product\Models\Product;
use Modules\Product\Transformers\IndexProductResource;
use Modules\Product\Http\Controllers\ProductController;
use Modules\Product\Http\Controllers\StorefrontController;
use Modules\Product\Http\Controllers\ShowcaseController;

if (config('panel.commerce') && config('installations.mode') === 'store') {
    Route::prefix('v1/storefront')->middleware('throttle:120,1,storefront')->controller(StorefrontController::class)->group(function () {
        Route::get('home', 'home');
        Route::get('layout', 'layout');
        Route::get('products', 'products');
        Route::get('products/{product}', 'product')->whereNumber('product');
        Route::get('locations', 'locations');
        Route::get('sitemap', 'sitemap');
    });

    Route::prefix('v1/admin/showcase')->middleware(['auth:api', 'can:content.manage', 'throttle:60,1,showcase'])
        ->controller(ShowcaseController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('products', 'products');
            Route::put('footer', 'footer');
            Route::post('logo', 'logo');
            Route::put('{section}', 'update')->whereIn('section', ['latest', 'bestsellers', 'offers', 'categories']);
        });
}

Route::prefix('/v1/product/')->middleware('auth:api')->group(function () {
    Route::get('/', [ProductController::class, 'index'])->can('products.view');
    Route::get('/{product}', [ProductController::class, 'show'])->can('products.view');
    Route::post('/', [ProductController::class, 'store'])->can('products.create');
    Route::post('/increase-prices', [ProductController::class, 'increasePrices'])
        ->middleware('throttle:10,1,product-prices')->can('products.update');
    Route::put('/{product}', [ProductController::class, 'update'])->can('products.update');
    Route::patch('/thumbnail/{product}/delete', [ProductController::class, 'thumbnail'])->can('products.update');
    Route::patch('/image/{product}/delete', [ProductController::class, 'product_image'])->can('products.update');
    Route::delete('/{product}', [ProductController::class, 'destroy'])->can('products.delete');
});

Route::prefix('v1')->middleware(['auth:api', 'throttle:60,1,panel'])->group(function () {
    Route::get('catalog', fn () => IndexProductResource::collection(Product::where('status', true)->with('properties')->paginate(25)));
    Route::get('product-options', [ProductController::class, 'options']);
});
