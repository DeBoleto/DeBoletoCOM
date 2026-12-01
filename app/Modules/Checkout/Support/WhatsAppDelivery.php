<?php

namespace App\Modules\Checkout\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Como en deboletox, las compras web de las categorías de
 * `checkout.whatsapp_skip_categories` (Olmecas) no se envían por WhatsApp,
 * salvo que el evento sea de bonos.
 */
final class WhatsAppDelivery
{
    public static function allowed(?Model $event): bool
    {
        if ($event === null) {
            return false;
        }

        if ((int) $event->bono === 1) {
            return true;
        }

        $skipped = array_map('intval', (array) config('checkout.whatsapp_skip_categories', []));

        return ! in_array((int) $event->pk_evento_categoria, $skipped, true);
    }
}
