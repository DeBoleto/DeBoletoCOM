<?php

namespace App\Modules\Checkout\Services;

use App\Modules\BoxOffice\Services\Checkout\CommissionCalculator;
use App\Modules\BoxOffice\Services\Checkout\TicketLine;
use App\Modules\Checkout\Exceptions\CheckoutException;
use App\Modules\Checkout\Support\WebCart;
use App\Modules\Events\Enums\CommissionType;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Orders\Models\EventosComprasTipos;

/**
 * Stripe cobra otra comisión que OpenPay: el cargo bancario de cada boleto se
 * recalcula con comision_porcentaje del tipo de compra de Stripe
 * (checkout.stripe_payment_type). El cargo por servicio no cambia.
 */
class StripeFees
{
    public function __construct(private readonly CommissionCalculator $commissions) {}

    /**
     * @throws CheckoutException si el tipo de compra de Stripe no existe.
     */
    public function rate(): float
    {
        $rate = EventosComprasTipos::query()->whereKey((int) config('checkout.stripe_payment_type'))->value('comision_porcentaje');

        if ($rate === null) {
            throw new CheckoutException('El pago con Stripe no está disponible en este momento.');
        }

        return (float) $rate;
    }

    /**
     * El mismo carrito con el cargo bancario de Stripe en cada boleto que lo
     * lleva (los boletos sin cargo bancario se quedan en cero).
     *
     * @throws CheckoutException
     */
    public function apply(WebCart $cart, EventoVista $event): WebCart
    {
        $rate = $this->rate();
        $type = CommissionType::tryFrom((int) $event->pk_evento_comision_tipo);
        $tenPercent = CommissionCalculator::tenPercentServiceFee($event->pk_evento, $event->pk_evento_categoria);

        $lines = array_map(fn (TicketLine $line) => $line->chargesFees() && $line->paymentFee > 0
            ? $line->withPaymentFee($this->commissions->paymentFee($type, $line->price, $line->serviceFee, $rate, true, $tenPercent))
            : $line, $cart->selection->lines);

        return new WebCart($cart->selection->withLines($lines), $cart->parking, $cart->heldUntil, $cart->participants);
    }
}
