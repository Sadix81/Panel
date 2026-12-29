<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\Http\Controllers\AuthController;
use Modules\Auth\Http\Controllers\CustomerAuthController;

if (config('installations.mode') === 'store' && config('panel.commerce')) {
    Route::prefix('v1/storefront/auth')->middleware('throttle:account')->controller(CustomerAuthController::class)->group(function () {
        Route::post('register', 'register');
        Route::post('confirm', 'confirm');
        Route::post('login', 'login');
        Route::post('forgot', 'forgot');
    });
}

Route::prefix('auth/user')->middleware('throttle:account')->controller(AuthController::class)->group(function () {
    if (config('installations.mode') !== 'central' && (! config('panel.commerce') || app()->environment('local', 'testing'))) {
        Route::post('register', 'register');
    }
    Route::post('login', 'login');
    Route::post('login/verify', 'verifyLogin');
    Route::post('email/verify', 'verifyEmail');
    Route::post('email/resend', 'resend');
});
Route::put('auth/user/twofactor', [AuthController::class, 'twoFactor'])->middleware(['auth:api','throttle:5,1,credentials']);
Route::post('auth/user/logout', [AuthController::class, 'logout'])->middleware('auth:api');
