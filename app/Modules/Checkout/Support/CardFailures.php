<?php

namespace App\Modules\Checkout\Support;

use App\Modules\Payments\Stripe\StripeCheckout;
use Illuminate\Support\Facades\Cache;

/**
 * Intentos con tarjeta que OpenPay rechazó, por cliente y evento. Al llegar a
 * `checkout.stripe_after_failures` el cliente puede pagar con Stripe.
 */
class CardFailures
{
    public function __construct(private readonly StripeCheckout $stripe) {}

    public function record(int $customerId, int $eventId): int
    {
        $key = $this->key($customerId, $eventId);

        Cache::add($key, 0, now()->addMinutes((int) config('checkout.stripe_failure_minutes')));

        return (int) Cache::increment($key);
    }

    public function count(int $customerId, int $eventId): int
    {
        return (int) Cache::get($this->key($customerId, $eventId), 0);
    }

    public function stripeAvailable(int $customerId, int $eventId): bool
    {
        $threshold = (int) config('checkout.stripe_after_failures');

        return $threshold > 0 && $this->stripe->configured() && $this->count($customerId, $eventId) >= $threshold;
    }

    public function clear(int $customerId, int $eventId): void
    {
        Cache::forget($this->key($customerId, $eventId));
    }

    private function key(int $customerId, int $eventId): string
    {
        return "checkout:card_failures:{$customerId}:{$eventId}";
    }
}
