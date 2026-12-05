<?php

use Illuminate\Support\Facades\Route;
use Modules\Faq\Http\Controllers\FaqController;

Route::prefix('/v1/faq/')->middleware('auth:api')->group(function () {
    Route::get('/', [FaqController::class, 'index']);
    Route::post('/', [FaqController::class, 'store'])->can('content.manage');
    Route::get('/{faq}', [FaqController::class, 'show']);
    Route::put('/{faq}', [FaqController::class, 'update'])->can('content.manage');
    Route::delete('/{faq}', [FaqController::class, 'destroy'])->can('content.manage');
});
