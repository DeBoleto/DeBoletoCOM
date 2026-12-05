<?php

namespace App\Modules\BoxOffice\Services\Checkout;

use App\Modules\Checkout\Exceptions\CheckoutException;
use App\Modules\Checkout\Services\CouponResolver;

/**
 * Código promocional en la venta de taquilla: se valida con las mismas reglas
 * que la venta web y su descuento se aplica después de la promoción (2x1,
 * paquetes, especiales), repartido en el precio de los boletos pagados que
 * cubre el código.
 */
class BoxOfficeCoupon
{
    public function __construct(private readonly CouponResolver $coupons) {}

    /**
     * @throws CheckoutException cuando el código no aplica a la venta.
     */
    public function apply(CheckoutState $state, string $code): CheckoutState
    {
        $paid = array_filter($state->lines, fn (TicketLine $line) => ! $line->courtesy && $line->price > 0);
        $coupon = $this->coupons->resolve(
            $code,
            $state->eventId,
            collect($paid)->countBy(fn (TicketLine $line) => $line->localityId)->all(),
        );

        $covered = array_filter($paid, fn (TicketLine $line) => $coupon->covers($line));
        $subtotal = array_sum(array_map(fn (TicketLine $line) => $line->price, $covered));
        $discount = min($coupon->discount($subtotal, 0.0, count($covered)), $subtotal);

        if ($discount <= 0) {
            throw new CheckoutException('El código no genera descuento en estos boletos.');
        }

        $lines = $state->lines;
        $remaining = $discount;
        $last = array_key_last($covered);

        foreach ($covered as $index => $line) {
            $share = $index === $last ? $remaining : round($discount * ($line->price / $subtotal), 2);
            $share = min($share, $line->price);
            $remaining = round($remaining - $share, 2);
            $lines[$index] = $line->withPrice(round($line->price - $share, 2));
        }

        return $state->withCoupon($lines, [
            'id' => $coupon->id,
            'code' => $coupon->code,
            'description' => $coupon->description(),
            'discount' => round($discount, 2),
        ]);
    }
}
