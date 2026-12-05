<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\Http\Controllers\AuthController;

Route::prefix('auth/user')->middleware('throttle:account')->controller(AuthController::class)->group(function () {
    if (config('installations.mode') !== 'central') {
        Route::post('register', 'register');
    }
    Route::post('login', 'login');
    Route::post('login/verify', 'verifyLogin');
    Route::post('email/verify', 'verifyEmail');
    Route::post('email/resend', 'resend');
});
Route::put('auth/user/twofactor', [AuthController::class, 'twoFactor'])->middleware(['auth:api','throttle:5,1,credentials']);
Route::post('auth/user/logout', [AuthController::class, 'logout'])->middleware('auth:api');
