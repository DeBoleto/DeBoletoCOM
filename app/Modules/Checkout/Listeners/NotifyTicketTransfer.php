<?php

namespace App\Modules\Checkout\Listeners;

use App\Modules\BoxOffice\Services\Delivery\WhatsAppTicketSender;
use App\Modules\Checkout\Events\TicketsTransferred;
use App\Modules\Checkout\Events\TicketTransferOffered;
use App\Modules\Checkout\Mail\PurchaseTicketsMail;
use App\Modules\Checkout\Mail\TicketTransferAcceptedMail;
use App\Modules\Checkout\Mail\TicketTransferOfferMail;
use App\Modules\Checkout\Models\BoletoTraspaso;
use App\Modules\Events\Models\Views\EventoFuncionVista;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Avisos de un traspaso de boletos: el enlace a quien recibe (correo o
 * WhatsApp), y al aceptarse, el aviso a quien envió y los boletos a quien
 * recibió. Un aviso que falla se registra y no deshace el traspaso.
 */
class NotifyTicketTransfer implements ShouldQueue
{
    public function __construct(private readonly WhatsAppTicketSender $whatsapp) {}

    public function offered(TicketTransferOffered $event): void
    {
        $transfer = BoletoTraspaso::query()->withCount('detalles')->find($event->transferId);

        if ($transfer === null) {
            return;
        }

        $show = EventoVista::query()->find($transfer->pk_evento);
        $origin = EventosCompras::query()->find($transfer->pk_evento_compra_origen);
        $function = $origin ? EventoFuncionVista::query()->find($origin->pk_evento_funcion) : null;
        $sender = trim((string) Usuarios::query()->find($transfer->pk_usuario_origen)?->nombre) ?: 'Alguien';
        $eventName = (string) ($show?->evento ?? 'tu evento');
        $date = $function ? trim($function->fecha_natural.' '.$function->hora_natural) : null;
        $url = route('transfer.show', $event->token);
        $count = (int) $transfer->detalles_count;

        $this->attempt($transfer, 'enlace', function () use ($transfer, $sender, $eventName, $date, $count, $url) {
            if ($transfer->destino_correo) {
                Mail::to($transfer->destino_correo)->send(new TicketTransferOfferMail(
                    $sender, $eventName, $date, $count, $url, $transfer->vence_fecha->format('d/m/Y H:i'),
                ));

                return;
            }

            $tickets = $count === 1 ? '1 boleto' : "{$count} boletos";
            $this->whatsapp->sendText((string) $transfer->destino_telefono,
                "Hola, {$sender} te envió {$tickets} para {$eventName}".($date ? " ({$date})" : '').".\n\n"
                ."Acéptalos aquí para que queden a tu nombre:\n{$url}\n\n"
                .'El enlace vence el '.$transfer->vence_fecha->format('d/m/Y H:i').'. No lo compartas.');
        });
    }

    public function transferred(TicketsTransferred $event): void
    {
        $transfer = BoletoTraspaso::query()->withCount('detalles')->find($event->transferId);
        $purchase = $transfer?->pk_evento_compra_destino ? EventosCompras::query()->find($transfer->pk_evento_compra_destino) : null;

        if ($transfer === null || $purchase === null) {
            return;
        }

        $eventName = (string) (EventoVista::query()->find($transfer->pk_evento)?->evento ?? 'tu evento');
        $sender = Usuarios::query()->find($transfer->pk_usuario_origen);
        $count = (int) $transfer->detalles_count;

        if ($sender?->correo) {
            $this->attempt($transfer, 'aviso al remitente', fn () => Mail::to($sender->correo)
                ->send(new TicketTransferAcceptedMail($eventName, $count, $transfer->maskedDestination())));
        }

        $this->attempt($transfer, 'boletos al destinatario', function () use ($transfer, $purchase, $eventName) {
            if ($transfer->destino_correo) {
                Mail::to($transfer->destino_correo)->send(new PurchaseTicketsMail(
                    $eventName, (string) $purchase->pk_evento_compra, route('ticket.shared', $purchase->codigo),
                ));

                return;
            }

            $this->whatsapp->sendLink($purchase, (string) $transfer->destino_telefono);
        });
    }

    private function attempt(BoletoTraspaso $transfer, string $what, callable $send): void
    {
        try {
            $send();
        } catch (Throwable $exception) {
            Log::warning("No se pudo enviar el {$what} del traspaso", ['traspaso' => $transfer->pk_boleto_traspaso, 'error' => $exception->getMessage()]);
        }
    }
}
