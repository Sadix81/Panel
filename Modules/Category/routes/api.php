<?php

use Illuminate\Support\Facades\Route;
use Modules\Category\Http\Controllers\CategoryController;

Route::prefix('v1')->middleware(['auth:api', 'can:catalog.manage'])->group(function () {
    Route::get('category-options', [CategoryController::class, 'options']);
    Route::apiResource('category', CategoryController::class);
    Route::patch('category/delete/{category}/image', [CategoryController::class, 'remove_category_image']);
});
