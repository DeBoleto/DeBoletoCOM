<?php

namespace App\Modules\Orders\Enums;

/**
 * Catálogo reembolso_compra.estatus (valores que usa deboletox).
 */
enum RefundStatus: int
{
    case Received = 0;
    case Refunded = 2;

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Recibida y en proceso',
            self::Refunded => 'Reembolsada',
        };
    }
}
