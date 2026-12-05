<?php

use Illuminate\Support\Facades\Route;
use Modules\Material\Http\Controllers\MaterialController;

Route::prefix('v1')->middleware(['auth:api', 'can:catalog.manage'])->group(function () {
    Route::apiResource('material', MaterialController::class);
});
