<?php

use Illuminate\Support\Facades\Route;
use Modules\Product\Models\Product;
use Modules\Product\Transformers\IndexProductResource;
use Modules\Product\Http\Controllers\ProductController;

Route::prefix('/v1/product/')->middleware('auth:api')->group(function () {
    Route::get('/', [ProductController::class, 'index'])->can('products.view');
    Route::get('/{product}', [ProductController::class, 'show'])->can('products.view');
    Route::post('/', [ProductController::class, 'store'])->can('products.create');
    Route::put('/{product}', [ProductController::class, 'update'])->can('products.update');
    Route::patch('/thumbnail/{product}/delete', [ProductController::class, 'thumbnail'])->can('products.update');
    Route::patch('/image/{product}/delete', [ProductController::class, 'product_image'])->can('products.update');
    Route::delete('/{product}', [ProductController::class, 'destroy'])->can('products.delete');
});

Route::prefix('v1')->middleware(['auth:api', 'throttle:60,1,panel'])->group(function () {
    Route::get('catalog', fn () => IndexProductResource::collection(Product::where('status', true)->with('properties')->paginate(25)));
    Route::get('product-options', [ProductController::class, 'options']);
});
