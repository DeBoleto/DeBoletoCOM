<?php

namespace App\Modules\Checkout\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Quien recibe aceptó el traspaso: ya tiene su compra con los boletos nuevos.
 */
class TicketsTransferred
{
    use Dispatchable;

    public function __construct(public readonly int $transferId) {}
}
