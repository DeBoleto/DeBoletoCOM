<?php

use App\Modules\Checkout\Http\Controllers\OpenPayWebhookController;
use App\Modules\Checkout\Http\Controllers\OrderController;
use App\Modules\Checkout\Http\Controllers\PaymentController;
use App\Modules\Checkout\Http\Controllers\SeatsController;
use App\Modules\Checkout\Http\Controllers\StageMapController;
use App\Modules\Checkout\Http\Controllers\StripeWebhookController;
use App\Modules\Checkout\Http\Controllers\TicketTransferController;
use App\Modules\Checkout\Http\Controllers\VirtualQueueController;
use App\Modules\Checkout\Http\Middleware\EnterVirtualQueue;
use App\Modules\Users\Http\Middleware\EnsureCustomer;
use Illuminate\Support\Facades\Route;

// Compra web: fecha y boletos (mapa con varias zonas) → pago → confirmación.
// Con fila virtual (EnterVirtualQueue) solo se controla la elección de asientos.
Route::middleware('web')->group(function () {
    Route::get('checkoutprocess/{slug}', [SeatsController::class, 'show'])->middleware(EnterVirtualQueue::class)->name('checkout.process');
    Route::get('evento/{slug}/asientos', [SeatsController::class, 'legacy'])->name('event.seats');
    Route::get('eventos/mapa/{evento}', [StageMapController::class, 'show'])->whereNumber('evento')->middleware(EnterVirtualQueue::class)->name('checkout.map');

    // Traspaso de boletos: quien recibe abre el enlace e inicia sesión con la
    // cuenta del correo al que se envió para aceptar.
    Route::get('traspaso/{token}', [TicketTransferController::class, 'show'])->where('token', '[a-f0-9]{64}')->name('transfer.show');
    Route::get('traspaso/{token}/entrar', [TicketTransferController::class, 'login'])->where('token', '[a-f0-9]{64}')->middleware(EnsureCustomer::class)->name('transfer.login');
    Route::post('traspaso/{token}/aceptar', [TicketTransferController::class, 'accept'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1')->name('transfer.accept');

    Route::prefix('compra')->name('checkout.')->group(function () {
        Route::get('confirmacion', [PaymentController::class, 'return'])->name('return');
        Route::get('stripe/regreso', [PaymentController::class, 'stripeReturn'])->name('stripe.return');

        Route::whereNumber('evento')->group(function () {
            Route::get('fila/{evento}', [VirtualQueueController::class, 'show'])->name('queue');
            Route::get('fila/{evento}/estado', [VirtualQueueController::class, 'status'])->name('queue.status');

            Route::get('{evento}/funciones/{funcion}/secciones/{seccion}', [SeatsController::class, 'section'])
                ->whereNumber('funcion')
                ->middleware([EnterVirtualQueue::class, 'throttle:120,1'])
                ->name('section');
            Route::get('{evento}/funciones/{funcion}/mapa', [StageMapController::class, 'venue'])
                ->whereNumber('funcion')
                ->middleware([EnterVirtualQueue::class, 'throttle:60,1'])
                ->name('venue');
            Route::post('{evento}/asientos', [SeatsController::class, 'hold'])->middleware([EnterVirtualQueue::class, 'throttle:90,1'])->name('hold');
            Route::post('{evento}/seleccion', [SeatsController::class, 'store'])->middleware('throttle:30,1')->name('selection');
            Route::post('{evento}/vaciar', [SeatsController::class, 'clear'])->middleware('throttle:30,1')->name('clear');
            Route::post('{evento}/cancelar', [SeatsController::class, 'cancel'])->name('cancel');

            Route::get('{evento}/pago', [PaymentController::class, 'show'])->name('payment');
            Route::post('{evento}/cotizacion', [PaymentController::class, 'quote'])->middleware('throttle:30,1')->name('quote');
            Route::post('{evento}/pago', [PaymentController::class, 'pay'])->middleware('throttle:10,1')->name('pay');
            Route::post('{evento}/tarjeta-rechazada', [PaymentController::class, 'cardFailed'])->middleware('throttle:10,1')->name('card-failed');
        });

        Route::whereUuid('codigo')->group(function () {
            Route::get('{codigo}', [OrderController::class, 'show'])->name('complete');
            Route::get('{codigo}/boletos.pdf', [OrderController::class, 'tickets'])->name('tickets');
        });
    });
});

// Sin sesión ni CSRF: OpenPay se autentica con Basic Auth.
Route::post('webhooks/openpay', OpenPayWebhookController::class)
    ->middleware('throttle:240,1')
    ->name('webhooks.openpay');

// Sin sesión ni CSRF: Stripe firma cada aviso con el secreto del webhook.
Route::post('webhooks/stripe', StripeWebhookController::class)
    ->middleware('throttle:240,1')
    ->name('webhooks.stripe');
