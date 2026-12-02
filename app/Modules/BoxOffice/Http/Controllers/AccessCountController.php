<?php

namespace App\Modules\BoxOffice\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Events\Models\Eventos;
use App\Modules\Shared\Models\LegacyModel;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Models\EventosContadorBoletos;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
    public function scan(string $codigo, int $tipo): JsonResponse
    {
        $code = trim($codigo);

        return DB::transaction(function () use ($code) {
            $ticket = $this->find($code);

            if ($ticket === null) {
                return $this->reply(false, 'El código del boleto ingresado no existe.');
            }

            $event = Eventos::query()->find($ticket->pk_evento, ['pk_evento', 'evento', 'pk_evento_status']);

            if ($event === null || $event->pk_evento_status !== Eventos::STATUS_PUBLISHED) {
                return $this->reply(false, 'No se pueden registrar boletos de este evento. No disponible.', $code, $event?->evento);
            }

            if (in_array(TicketStatus::tryFrom($ticket->pk_evento_funcion_boleto_status), [TicketStatus::Blocked, TicketStatus::Replaced], true)) {
                return $this->reply(false, 'Este boleto fue cancelado o reemplazado.', $code, $event->evento, $ticket);
            }

            $previous = EventosContadorBoletos::query()->where('pk_evento_funcion_boleto', $ticket->pk_evento_funcion_boleto)->first();

            if ($previous !== null) {
                $at = Carbon::parse($previous->creacion_fecha)->format('H:i');

                return $this->reply(false, "El boleto ya fue escaneado a las {$at} h.", $code, $event->evento, $ticket);
            }

            (new EventosContadorBoletos)->forceFill([
                'pk_evento' => $ticket->pk_evento,
                'pk_evento_funcion' => $ticket->pk_evento_funcion,
                'pk_evento_funcion_boleto' => $ticket->pk_evento_funcion_boleto,
            ])->save();

            $ticket->forceFill(['escaneado' => 1])->save();

            return $this->reply(true, 'El código se registró con éxito.', $code, $event->evento, $ticket, [
                'entered' => EventosContadorBoletos::query()->where('pk_evento', $ticket->pk_evento)->count(),
            ]);
        });
    }

    /**
     * Acepta el folio numérico (con o sin ceros a la izquierda, como en el
     * código de barras impreso) o el código del boleto digital.
     */
    private function find(string $code): ?EventosFuncionesBoletos
    {
        $query = EventosFuncionesBoletos::query()->lockForUpdate();

        if (str_contains($code, '-')) {
            return $query->where('codigo_digital', $code)->first();
        }

        $id = ltrim(preg_replace('/^[A-D]|[A-D]$/i', '', $code), '0');

        return ctype_digit($id) ? $query->find((int) $id) : null;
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
