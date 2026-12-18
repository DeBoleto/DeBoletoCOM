<?php

namespace App\Modules\Orders\Enums;

/**
 * Catálogo eventos_compras.estatus (valores que usa deboletox).
 */
enum PurchaseStatus: int
{
    case Paid = 0;
    case ChargedBack = 1;
    case Rejected = 2;
    case Cancelled = 3;
    case AwaitingTransfer = 4;
    case AwaitingPayment = 5;
    // Todos sus boletos se transfirieron a otras personas; su dinero sigue contando.
    case Transferred = 6;

    /**
     * Compras cuyo dinero cuenta en reportes: las pagadas y las que se
     * transfirieron completas (la compra nueva del traspaso va en $0).
     *
     * @return list<int>
     */
    public static function moneyStatuses(): array
    {
        return [self::Paid->value, self::Transferred->value];
    }

    public function isPending(): bool
    {
        return $this === self::AwaitingPayment || $this === self::AwaitingTransfer;
    }
}
