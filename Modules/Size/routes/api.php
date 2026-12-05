<?php

use Illuminate\Support\Facades\Route;
use Modules\Size\Http\Controllers\SizeController;

Route::prefix('v1')->middleware(['auth:api', 'can:catalog.manage'])->group(function () {
    Route::apiResource('size', SizeController::class);
});
