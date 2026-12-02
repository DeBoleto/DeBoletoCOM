<?php

namespace App\Modules\Checkout\Listeners;

use App\Modules\BoxOffice\Services\Delivery\WhatsAppTicketSender;
use App\Modules\Checkout\Events\WebPurchasePaid;
use App\Modules\Checkout\Mail\PurchaseTicketsMail;
use App\Modules\Checkout\Support\WhatsAppDelivery;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Shared\Models\LegacyModel;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envía por correo el enlace a los boletos digitales y, si el cliente lo pidió, también por WhatsApp;
 * si el correo falla, el WhatsApp se intenta de todos modos.
 * Como en deboletox, no se manda en eventos de Olmecas (salvo bonos) y, si el WhatsApp sale, los boletos
 * emitidos de la compra quedan marcados como impresos.
 */
class DeliverPurchaseTickets implements ShouldQueue
{
    public int $tries = 3;

    public function __construct(private readonly WhatsAppTicketSender $whatsapp) {}

    public function handle(WebPurchasePaid $event): void
    {
        $purchase = EventosCompras::query()->with(['usuario', 'evento'])->findOrFail($event->purchaseId);

        if (config('checkout.purchase_email')) {
            try {
                Mail::to($purchase->usuario->correo)->send(new PurchaseTicketsMail(
                    (string) $purchase->evento?->evento,
                    $purchase->codigo,
                    route('ticket.shared', $purchase->codigo),
                ));
            } catch (Throwable $exception) {
                Log::error('No se pudo enviar por correo la compra web', ['compra' => $purchase->pk_evento_compra, 'message' => $exception->getMessage()]);
            }
        }

        if ($event->whatsappPhone && WhatsAppDelivery::allowed($purchase->evento)) {
            try {
                $this->whatsapp->sendLink($purchase, $event->whatsappPhone);

                $purchase->boletos()
                    ->where('pk_evento_funcion_boleto_status', TicketStatus::Issued->value)
                    ->update(['impresion' => 1, 'modificacion_fecha' => Carbon::now(LegacyModel::legacyTimezone())]);
            } catch (Throwable $exception) {
                Log::warning('No se pudo enviar la compra web por WhatsApp', ['compra' => $purchase->pk_evento_compra, 'message' => $exception->getMessage()]);
            }
        }
    }
}
