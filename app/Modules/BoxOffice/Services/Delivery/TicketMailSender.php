<?php

namespace App\Modules\BoxOffice\Services\Delivery;

use App\Modules\BoxOffice\Services\Printing\TicketPrintService;
use App\Modules\Checkout\Mail\PurchaseTicketsMail;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Orders\Enums\DeliveryMethod;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Support\Facades\Mail;

/**
 * Envía por correo el enlace al boleto digital de una venta de taquilla, con
 * el mismo correo de la venta web y el mismo enlace que el WhatsApp de taquilla.
 */
class TicketMailSender
{
    public function __construct(private readonly TicketPrintService $printing) {}

    public function send(EventosCompras $purchase, string $email, Usuarios $seller): EventoVista
    {
        $event = EventoVista::query()->findOrFail($purchase->pk_evento);

        Mail::to($email)->send(new PurchaseTicketsMail(
            (string) $event->evento,
            (string) $purchase->codigo,
            config('boxoffice.digital_ticket_url').$purchase->codigo,
        ));

        $this->printing->markDelivered(
            $purchase->boletos()->where('pk_evento_funcion_boleto_status', TicketStatus::Pending->value),
            $seller,
            printed: false,
        );
        $this->printing->recordDelivery([$purchase->pk_evento_compra], DeliveryMethod::Email, $seller);

        return $event;
    }
}
