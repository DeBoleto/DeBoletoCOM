<?php

namespace App\Modules\Checkout\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Checkout\Services\PaymentProcessor;
use App\Modules\Checkout\Services\PendingPurchaseWriter;
use App\Modules\Checkout\Services\PurchaseFinalizer;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Payments\Exceptions\PaymentException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Notificaciones de Stripe Checkout. Cada aviso viene firmado con el secreto
 * del webhook y, aun así, el estado de la sesión se vuelve a consultar a Stripe.
 */
class StripeWebhookController extends Controller
{
    private const EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.async_payment_failed',
        'checkout.session.expired',
    ];

    private const TOLERANCE_SECONDS = 300;

    public function __invoke(Request $request, PaymentProcessor $payments, PurchaseFinalizer $finalizer): JsonResponse
    {
        if (! $this->signed($request)) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        $sessionId = $request->input('data.object.id');

        if (! in_array($request->input('type'), self::EVENTS, true) || ! is_string($sessionId) || $sessionId === '') {
            return response()->json(['status' => 'ignored']);
        }

        $purchase = EventosCompras::query()
            ->where('pk_stripe', $sessionId)
            ->whereIn('pk_evento_compra_tipo', PaymentType::Web->codes())
            ->first();

        if ($purchase === null || ($finalizer->snapshot($purchase)['source'] ?? null) !== PendingPurchaseWriter::SOURCE) {
            return response()->json(['status' => 'ignored']);
        }

        try {
            $payments->sync($purchase);
        } catch (PaymentException $exception) {
            Log::warning('No se pudo consultar la sesión de Stripe del webhook', ['sesion' => $sessionId, 'message' => $exception->getMessage()]);

            return response()->json(['message' => 'Reintentar.'], 503);
        }

        return response()->json(['status' => 'ok']);
    }

    /**
     * Encabezado Stripe-Signature: t={timestamp},v1={HMAC-SHA256("{t}.{cuerpo}")}.
     */
    private function signed(Request $request): bool
    {
        $secret = (string) config('services.stripe.webhook_secret');

        if ($secret === '') {
            Log::error('El webhook de Stripe no tiene STRIPE_WEBHOOK_SECRET configurado.');

            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', (string) $request->header('Stripe-Signature')) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || abs(time() - $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
