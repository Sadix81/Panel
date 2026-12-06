<?php

use Illuminate\Support\Facades\Route;
use Modules\Weight\Http\Controllers\WeightController;

Route::prefix('v1')->middleware(['auth:api', 'can:catalog.manage'])->group(function () {
    Route::get('weight-units', [WeightController::class, 'units']);
    Route::post('weight-units', [WeightController::class, 'createUnit']);
    Route::apiResource('weight', WeightController::class);
});
