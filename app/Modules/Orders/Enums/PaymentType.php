<?php

namespace App\Modules\Orders\Enums;

/**
 * Catálogo eventos_compras_tipos.pk_evento_compra_tipo.
 */
enum PaymentType: int
{
    case Cash = 1;
    case Terminal = 2;
    case Web = 3;
    case Courtesy = 4;
    case Exchange = 5;
    case Transfer = 6;
    case Stripe = 8;

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Efectivo',
            self::Terminal => 'Terminal bancaria',
            self::Web => 'Venta web',
            self::Courtesy => 'Cortesía',
            self::Exchange => 'Canje',
            self::Transfer => 'Transferencia',
            self::Stripe => 'Venta web (Stripe)',
        };
    }

    /**
     * Valores de eventos_compras.pk_evento_compra_tipo que cuentan como esta
     * forma de pago: la venta web incluye los pagos con Stripe.
     *
     * @return list<int>
     */
    public function codes(): array
    {
        return $this === self::Web ? [self::Web->value, self::Stripe->value] : [$this->value];
    }

    public function isOnline(): bool
    {
        return $this === self::Web || $this === self::Stripe;
    }

    public static function isOnlineCode(?int $code): bool
    {
        return in_array($code, self::Web->codes(), true);
    }

    /**
     * Forma de pago para listados y Excel: el nombre del catálogo, salvo los
     * pagos con Stripe, que se marcan aparte.
     */
    public static function displayName(?int $code, ?string $catalogName): ?string
    {
        return $code === self::Stripe->value ? self::Stripe->label() : $catalogName;
    }

    /**
     * @return list<self>
     */
    public static function boxOffice(): array
    {
        return [self::Cash, self::Terminal, self::Transfer];
    }
}
