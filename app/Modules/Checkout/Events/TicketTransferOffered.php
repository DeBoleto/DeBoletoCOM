<?php

namespace App\Modules\Checkout\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se inició un traspaso: hay que mandarle el enlace a quien recibe.
 */
class TicketTransferOffered
{
    use Dispatchable;

    public function __construct(
        public readonly int $transferId,
        public readonly string $token,
    ) {}
}
