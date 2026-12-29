<?php

use Illuminate\Support\Facades\Route;
use Modules\Dashboard\Http\Controllers\DashboardController;

Route::get('v1/admin/dashboard', DashboardController::class)->middleware(['auth:api', 'throttle:60,1,panel']);
Route::get('v1/admin/pending-counts', [DashboardController::class, 'pendingCounts'])
    ->middleware(['auth:api', 'throttle:30,1,pending-counts']);
