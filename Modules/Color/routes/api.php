<?php

use Illuminate\Support\Facades\Route;
use Modules\Color\Http\Controllers\ColorController;

Route::prefix('v1')->middleware(['auth:api', 'can:catalog.manage'])->group(function () {
    Route::apiResource('color', ColorController::class);
});
