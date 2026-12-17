<?php

namespace App\Modules\Payments\Stripe;

use App\Modules\Payments\Data\CardDetails;
use App\Modules\Payments\Data\Charge;
use App\Modules\Payments\Data\ChargeStatus;
use App\Modules\Payments\Exceptions\PaymentException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cobro con la página de pago de Stripe (Checkout Session): Stripe captura
 * la tarjeta y resuelve el 3D Secure; aquí solo se crea y se consulta la sesión.
 */
class StripeCheckout
{
    public const METHOD = 'stripe';

    public function configured(): bool
    {
        return (string) config('services.stripe.secret') !== '';
    }

    /**
     * @throws PaymentException
     */
    public function createSession(float $amount, string $orderId, string $description, ?string $email, string $successUrl, string $cancelUrl): Charge
    {
        $minutes = max(30, (int) config('checkout.stripe_session_minutes'));

        $response = $this->send(fn () => $this->client()
            ->asForm()
            ->withHeaders(['Idempotency-Key' => "checkout-{$orderId}"])
            ->post('/v1/checkout/sessions', array_filter([
                'mode' => 'payment',
                'payment_method_types' => $this->paymentMethods(),
                'locale' => 'es-419',
                'client_reference_id' => $orderId,
                'customer_email' => $email ?: null,
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'expires_at' => now()->addMinutes($minutes)->getTimestamp(),
                'metadata' => ['codigo' => $orderId],
                'payment_intent_data' => ['description' => $description, 'metadata' => ['codigo' => $orderId]],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'mxn',
                        'unit_amount' => (int) round($amount * 100),
                        'product_data' => ['name' => $description],
                    ],
                ]],
            ], fn ($value) => $value !== null)));

        return $this->toCharge((array) $response->json());
    }

    /**
     * @throws PaymentException
     */
    public function session(string $sessionId): Charge
    {
        $response = $this->send(fn () => $this->client()->get('/v1/checkout/sessions/'.rawurlencode($sessionId), [
            'expand' => ['payment_intent.latest_charge'],
        ]));

        return $this->toCharge((array) $response->json());
    }

    /**
     * Cierra una sesión abierta para que ya no se pueda pagar.
     *
     * @throws PaymentException
     */
    public function expire(string $sessionId): void
    {
        $this->send(fn () => $this->client()->post('/v1/checkout/sessions/'.rawurlencode($sessionId).'/expire'), allowConflict: true);
    }

    /**
     * Formas de pago de la página de Stripe (services.stripe.payment_methods); la tarjeta
     * siempre va.
     *
     * @return list<string>
     */
    private function paymentMethods(): array
    {
        $methods = array_intersect((array) config('services.stripe.payment_methods'), ['card', 'link']);

        return array_values(array_unique(['card', ...$methods]));
    }

    private function toCharge(array $session): Charge
    {
        $status = match (true) {
            ($session['payment_status'] ?? null) === 'paid' => ChargeStatus::Completed,
            ($session['status'] ?? null) === 'expired' => ChargeStatus::Cancelled,
            default => ChargeStatus::InProgress,
        };

        return new Charge(
            id: (string) ($session['id'] ?? ''),
            status: $status,
            amount: ((int) ($session['amount_total'] ?? 0)) / 100,
            orderId: isset($session['client_reference_id']) ? (string) $session['client_reference_id'] : null,
            method: self::METHOD,
            redirectUrl: ($session['status'] ?? null) === 'open' ? ($session['url'] ?? null) : null,
            card: $this->card($session),
            reference: $this->paymentIntent($session),
        );
    }

    /**
     * Id del pago (pi_…) con el que se busca o reembolsa en el panel de Stripe.
     */
    private function paymentIntent(array $session): ?string
    {
        $intent = $session['payment_intent'] ?? null;
        $id = is_array($intent) ? ($intent['id'] ?? null) : $intent;

        return is_string($id) && $id !== '' ? $id : null;
    }

    private function card(array $session): ?CardDetails
    {
        $charge = $session['payment_intent']['latest_charge'] ?? null;
        $card = is_array($charge) ? ($charge['payment_method_details']['card'] ?? null) : null;

        if (! is_array($card) || empty($card['last4'])) {
            return null;
        }

        return new CardDetails(
            null,
            'XXXXXXXXXXXX'.$card['last4'],
            (string) ($charge['billing_details']['name'] ?? ''),
            str_pad((string) ($card['exp_month'] ?? ''), 2, '0', STR_PAD_LEFT),
            substr((string) ($card['exp_year'] ?? ''), -2),
            null,
            $card['brand'] ?? null,
        );
    }

    /**
     * @param  callable(): Response  $request
     *
     * @throws PaymentException
     */
    private function send(callable $request, bool $allowConflict = false): Response
    {
        if (! $this->configured()) {
            throw new PaymentException('El pago con tarjeta no está disponible en este momento.');
        }

        try {
            $response = $request();
        } catch (ConnectionException $exception) {
            throw new PaymentException('No pudimos conectar con la página de pago. Intenta de nuevo.', null, $exception);
        }

        if ($response->successful() || ($allowConflict && $response->status() === 400)) {
            return $response;
        }

        throw new PaymentException('No se pudo procesar el pago. Intenta de nuevo.', (string) ($response->json('error.code') ?? $response->status()));
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl((string) config('services.stripe.base_url'))
            ->withToken((string) config('services.stripe.secret'))
            ->acceptJson()
            ->timeout((int) config('services.stripe.timeout', 20));
    }
}
