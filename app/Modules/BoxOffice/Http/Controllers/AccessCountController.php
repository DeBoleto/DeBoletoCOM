<?php

namespace App\Modules\BoxOffice\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Events\Models\Eventos;
use App\Modules\Shared\Models\LegacyModel;
use App\Modules\Tickets\Models\EventosContadorBoletos;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use App\Modules\Tickets\Services\TicketAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Control de acceso: registra cada boleto escaneado una sola vez.
 */
class AccessCountController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('BoxOffice/AccessCount/Index');
    }

    /**
     * Misma lógica que deboletox (tickets-count/get-boleto/{folio}/{tipo}):
     * el boleto debe existir, su evento estar activo y no haberse escaneado.
     * `tipo` (1 digital, 2 impreso) se recibe por compatibilidad, como allá no
     * cambia la validación.
     */
    public function scan(string $codigo, int $tipo, TicketAccess $access): JsonResponse
    {
        $code = trim($codigo);
        $scan = $access->register($code, [Eventos::STATUS_PUBLISHED]);
        $event = $scan['event']?->evento;
        $ticket = $scan['ticket'];

        return match ($scan['result']) {
            TicketAccess::NOT_FOUND => $this->reply(false, 'El código del boleto ingresado no existe.'),
            TicketAccess::UNAVAILABLE => $this->reply(false, 'No se pueden registrar boletos de este evento. No disponible.', $code, $event),
            TicketAccess::CANCELLED => $this->reply(false, 'Este boleto fue cancelado o reemplazado.', $code, $event, $ticket),
            TicketAccess::TRANSFERRED => $this->reply(false, 'Este boleto fue transferido.', $code, $event, $ticket),
            TicketAccess::ALREADY_SCANNED => $this->reply(false, 'El boleto ya fue escaneado a las '.Carbon::parse($scan['previous']->creacion_fecha)->format('H:i').' h.', $code, $event, $ticket),
            default => $this->reply(true, 'El código se registró con éxito.', $code, $event, $ticket, [
                'entered' => EventosContadorBoletos::query()->where('pk_evento', $ticket->pk_evento)->count(),
            ]),
        };
    }

    /**
     * Respuesta con la forma de deboletox (success, message, data.folio,
     * data.evento) más los datos que usa la pantalla nueva.
     */
    private function reply(bool $success, string $message, ?string $code = null, ?string $event = null, ?EventosFuncionesBoletos $ticket = null, array $extra = []): JsonResponse
    {
        return response()->json([
            'success' => $success,
            'message' => $message,
            'data' => $event === null ? null : ['folio' => $code, 'evento' => $event],
            'ticket' => $ticket ? [
                'id' => $ticket->pk_evento_funcion_boleto,
                'seat' => $ticket->isGeneralAdmission() ? null : $ticket->asiento,
            ] : null,
            'scannedAt' => Carbon::now(LegacyModel::legacyTimezone())->format('H:i:s'),
        ] + $extra);
    }
}
