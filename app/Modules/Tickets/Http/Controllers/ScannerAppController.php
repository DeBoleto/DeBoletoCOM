<?php

namespace App\Modules\Tickets\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tickets\Services\TicketAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * API de la app de escaneo (POST api/app/tickets/counter), con la misma
 * entrada (qr_data, id_evento) y respuesta que deboletox.
 */
class ScannerAppController extends Controller
{
    public function counter(Request $request, TicketAccess $access): JsonResponse
    {
        $code = trim((string) $request->input('qr_data', ''));
        $eventId = filter_var($request->input('id_evento'), FILTER_VALIDATE_INT);

        Log::info('Escaneo app', ['qr_data' => $code, 'id_evento' => $eventId]);

        if ($code === '' || $eventId === false) {
            return $this->reply(false, $this->notFound($code));
        }

        $scan = $access->register(
            $code,
            config('boxoffice.scanner_app.event_statuses'),
            $eventId,
            (int) config('boxoffice.scanner_app.user_id'),
            bonds: true,
        );

        $event = $scan['bond'] ? config('boxoffice.scanner_app.bond_event') : $scan['event']?->evento;

        return match ($scan['result']) {
            TicketAccess::NOT_FOUND => $this->reply(false, $this->notFound($code)),
            TicketAccess::UNAVAILABLE => $this->reply(false, 'No se pueden registrar boletos de este evento. No disponible.', $event),
            TicketAccess::CANCELLED => $this->reply(false, 'Este boleto fue cancelado o reemplazado.', $event),
            TicketAccess::TRANSFERRED => $this->reply(false, 'Este boleto fue transferido.', $event),
            TicketAccess::LOST => $this->reply(false, 'El boleto esta reportado como extraviado.', $event),
            TicketAccess::ALREADY_SCANNED => $this->reply(false, 'El boleto ya fue escaneado.', $event),
            default => $this->reply(true, 'El codigo registrado con exito.', $event, $code),
        };
    }

    private function notFound(string $code): string
    {
        return str_contains($code, '-')
            ? 'El codigo del boleto digital ingresado no existe.'
            : 'El codigo del boleto ingresado no existe.';
    }

    private function reply(bool $success, string $message, ?string $event = null, ?string $folio = null): JsonResponse
    {
        $data = null;

        if ($event !== null) {
            $data = $folio === null ? ['evento' => $event] : ['folio' => $folio, 'evento' => $event];
        }

        return response()->json([
            'success' => $success,
            'message' => $message,
            'message_extra' => '',
            'data' => $data,
        ]);
    }
}
