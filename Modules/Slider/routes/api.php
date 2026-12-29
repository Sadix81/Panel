<?php

use Illuminate\Support\Facades\Route;
use Modules\Slider\Http\Controllers\SliderController;

Route::prefix('v1/slider')->middleware('auth:api')->group(function () {
    Route::get('/', [SliderController::class, 'index'])->can('content.manage');
    Route::post('/', [SliderController::class, 'store'])->can('content.manage');
    Route::get('/homepage', [SliderController::class, 'homepage'])->can('content.manage');
    Route::put('/homepage', [SliderController::class, 'selectHomepage'])->can('content.manage');
    Route::post('/homepage', [SliderController::class, 'uploadHomepage'])->can('content.manage')->middleware('throttle:10,1,slides');
    Route::get('/{slider}', [SliderController::class, 'show'])->can('content.manage');
    Route::put('/{slider}', [SliderController::class, 'update'])->can('content.manage');
    Route::delete('/{slider}', [SliderController::class, 'destroy'])->can('content.manage');
});
