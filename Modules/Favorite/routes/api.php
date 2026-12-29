<?php

use Illuminate\Support\Facades\Route;
use Modules\Favorite\Http\Controllers\AdminFavoriteController;
use Modules\Favorite\Http\Controllers\FavoriteController;

Route::prefix('/v1/favorite/')->middleware(['auth:api', 'throttle:60,1,favorites'])->group(function () {
    Route::get('/', [FavoriteController::class, 'index']);
    Route::get('/selection', [FavoriteController::class, 'selection']);
    Route::post('/', [FavoriteController::class, 'store']);
    Route::delete('/{favorite}', [FavoriteController::class, 'remove']);
});

Route::prefix('v1')->middleware(['auth:api', 'throttle:60,1,panel'])->group(function () {
    Route::get('admin/users/{user}/favorites', [AdminFavoriteController::class, 'index'])->can('customers.favorites');
    Route::get('admin/favorites', [AdminFavoriteController::class, 'index'])->can('customers.favorites');
});
