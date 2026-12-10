<?php

namespace App\Modules\BoxOffice\Services\Checkout;

use App\Modules\Events\Enums\CommissionType;

/**
 * Comisiones por boleto (cargo por servicio y cargo bancario).
 *
 * El cargo por servicio es el mismo en efectivo, tarjeta en taquilla y en
 * línea. Con tarjeta el cargo bancario lleva el cargo fijo de la pasarela y
 * el IVA sobre ambos; en efectivo o transferencia es solo el porcentaje.
 */
class CommissionCalculator
{
    /**
     * @param  float  $serviceFeeBase  comisionWeb de la localidad (o de la localidad especial).
     * @param  float  $paymentFeeRate  comision_porcentaje de la forma de pago.
     * @param  bool  $card  Pago con tarjeta (terminal de taquilla o en línea).
     * @return array{service: float, payment: float}
     */
    public function calculate(
        ?CommissionType $type,
        float $price,
        float $serviceFeeBase,
        float $paymentFeeRate,
        bool $card,
        bool $tenPercentServiceFee = false,
    ): array {
        if ($price <= 0 || $type === null) {
            return ['service' => 0.0, 'payment' => 0.0];
        }

        $service = match ($type) {
            CommissionType::Percentage, CommissionType::PercentageNoCardFee => $price * ($serviceFeeBase / 100),
            CommissionType::Fixed, CommissionType::FixedNoCardFee => $serviceFeeBase,
        };

        return ['service' => $service, 'payment' => $this->paymentFee($type, $price, $service, $paymentFeeRate, $card, $tenPercentServiceFee)];
    }

    /**
     * Cargo bancario de un boleto con el cargo por servicio ya calculado.
     */
    public function paymentFee(
        ?CommissionType $type,
        float $price,
        float $service,
        float $paymentFeeRate,
        bool $card,
        bool $tenPercentServiceFee = false,
    ): float {
        if ($price <= 0) {
            return 0.0;
        }

        return match ($type) {
            CommissionType::Percentage => $this->bankFee($price * ($paymentFeeRate / 100), $card),
            CommissionType::Fixed => $this->bankFee($tenPercentServiceFee
                ? round(($price + $service) * 0.10)
                : ($price + $service) * ($paymentFeeRate / 100), $card),
            default => 0.0,
        };
    }

    /**
     * Eventos (o categorías) cuyo cargo bancario es el 10 % de boleto + cargo.
     */
    public static function tenPercentServiceFee(int $eventId, ?int $categoryId): bool
    {
        $rule = config('boxoffice.rules.ten_percent_service_fee');

        return in_array($eventId, $rule['events'], true) || in_array($categoryId, $rule['categories'], true);
    }

    /**
     * Tarjeta: porcentaje + cargo fijo de la pasarela + IVA de ambos.
     */
    private function bankFee(float $bank, bool $card): float
    {
        if (! $card) {
            return $bank;
        }

        $fixedFee = (float) config('boxoffice.gateway_fixed_fee', 2.5);
        $vat = (float) config('boxoffice.vat_rate', 0.16);

        return $bank + ($bank + $fixedFee) * $vat + $fixedFee;
    }
}
