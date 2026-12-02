<?php

use App\Modules\Orders\Http\Controllers\RefundController;
use Illuminate\Support\Facades\Route;

// Reembolsos de compras de eventos cancelados.
Route::middleware('web')->prefix('reembolsos')->name('refunds.')->controller(RefundController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('validar', 'check')->middleware('throttle:10,1')->name('check');
    Route::post('solicitud', 'store')->middleware('throttle:6,1')->name('store');
    Route::post('consultar', 'track')->middleware('throttle:10,1')->name('track');
    Route::post('reiniciar', 'reset')->name('reset');
    Route::get('comprobante', 'receipt')->name('receipt');
});
