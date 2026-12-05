<?php

use Illuminate\Support\Facades\Route;
use Modules\Ticket\Http\Controllers\TicketController;

Route::prefix('v1')->middleware(['auth:api', 'throttle:60,1,panel'])->group(function () {
    Route::post('tickets', [TicketController::class, 'store'])->middleware('throttle:10,1,submission');
    Route::get('tickets', [TicketController::class, 'index']);
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket');
    Route::post('tickets/{ticket}/messages', [TicketController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:15,1,detail');
});
