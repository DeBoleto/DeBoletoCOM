<?php

namespace App\Modules\Checkout\Support;

use App\Modules\Payments\Stripe\StripeCheckout;
use App\Modules\Users\Models\Usuarios;

/**
 * Clientes de prueba (CHECKOUT_TEST_CHARGE_USERS): sus compras con tarjeta se
 * cobran por un monto fijo para probar la pasarela en producción: en OpenPay
 * CHECKOUT_TEST_CHARGE_AMOUNT (1 peso) y en Stripe
 * CHECKOUT_TEST_CHARGE_STRIPE_AMOUNT, nunca menos de su mínimo de 10 MXN. La
 * compra y los boletos se registran con los totales reales.
 */
final class TestCharge
{
    /** Stripe no acepta cobros de menos de 10 MXN. */
    public const STRIPE_MINIMUM = 10.0;

    public static function appliesTo(Usuarios|int $customer, string $method = 'card'): bool
    {
        $id = $customer instanceof Usuarios ? (int) $customer->pk_usuario : $customer;

        return in_array($method, ['card', StripeCheckout::METHOD], true) && $id > 0 && in_array($id, self::users(), true);
    }

    public static function amount(string $method = 'card'): float
    {
        if ($method === StripeCheckout::METHOD) {
            return round(max(self::STRIPE_MINIMUM, (float) config('checkout.test_charge.stripe_amount', self::STRIPE_MINIMUM)), 2);
        }

        return round(max(0.01, (float) config('checkout.test_charge.amount', 1)), 2);
    }

    /**
     * @return list<int>
     */
    public static function users(): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', explode(',', (string) config('checkout.test_charge.users', ''))),
            fn (int $id) => $id > 0,
        )));
    }
}
