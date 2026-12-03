<?php

use App\Modules\Tickets\Http\Controllers\ScannerAppController;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->middleware(['api', 'throttle:600,1'])->group(function () {
    Route::post('app/tickets/counter', [ScannerAppController::class, 'counter'])->name('api.app.tickets.counter');
});
