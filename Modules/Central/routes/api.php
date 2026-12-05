<?php

use Illuminate\Support\Facades\Route;
use Modules\Central\Http\Controllers\CentralController;
use Modules\Central\Http\Middleware\InstallationAccess;

Route::prefix('central')->middleware(['auth:api', InstallationAccess::class.':central', 'throttle:30,1'])->group(function () {
    Route::get('installations', [CentralController::class, 'index']);
    Route::post('installations/{installation}/refresh', [CentralController::class, 'refresh']);
    Route::patch('installations/{installation}/admins/{admin}', [CentralController::class, 'change'])->whereNumber('admin')->middleware('throttle:5,1,credentials');
});
Route::prefix('installation')->middleware([InstallationAccess::class.':store', 'throttle:20,1'])->group(function () {
    Route::get('summary', [CentralController::class, 'summary']);
    Route::patch('admins/{admin}', [CentralController::class, 'storeChange'])->whereNumber('admin')->middleware('throttle:5,1,credentials');
});
