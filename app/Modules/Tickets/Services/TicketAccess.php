<?php

namespace App\Modules\Tickets\Services;

use App\Modules\Events\Models\Eventos;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Models\BonoAcceso;
use App\Modules\Tickets\Models\EventosContadorBoletos;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use Illuminate\Support\Facades\DB;

/**
 * Registro de acceso de un boleto (taquilla y app de escaneo): el boleto debe
 * existir, su evento estar en un estado permitido y no haberse escaneado antes.
 */
class TicketAccess
{
    public const REGISTERED = 'registered';

    public const NOT_FOUND = 'not_found';

    public const UNAVAILABLE = 'unavailable';

    public const CANCELLED = 'cancelled';

    public const TRANSFERRED = 'transferred';

    public const ALREADY_SCANNED = 'already_scanned';

    public const LOST = 'lost';

    /**
     * @param  list<int>  $allowedStatuses
     * @return array{result: string, event: ?Eventos, ticket: ?EventosFuncionesBoletos, previous: ?EventosContadorBoletos, bond: bool}
     */
    public function register(string $code, array $allowedStatuses, ?int $eventId = null, ?int $userId = null, bool $bonds = false): array
    {
        $code = trim($code);

        return DB::transaction(function () use ($code, $allowedStatuses, $eventId, $userId, $bonds) {
            $ticket = $this->find($code, $eventId);

            if ($ticket === null) {
                return $bonds && $code !== '' ? $this->registerBond($code) : $this->outcome(self::NOT_FOUND);
            }

            $event = Eventos::query()->find($ticket->pk_evento, ['pk_evento', 'evento', 'pk_evento_status']);

            if ($event === null || ! in_array((int) $event->pk_evento_status, $allowedStatuses, true)) {
                return $this->outcome(self::UNAVAILABLE, $event, $ticket);
            }

            if ((int) $ticket->pk_evento_funcion_boleto_status === TicketStatus::Transferred->value) {
                return $this->outcome(self::TRANSFERRED, $event, $ticket);
            }

            if (in_array(TicketStatus::tryFrom((int) $ticket->pk_evento_funcion_boleto_status), [TicketStatus::Blocked, TicketStatus::Replaced], true)) {
                return $this->outcome(self::CANCELLED, $event, $ticket);
            }

            $previous = EventosContadorBoletos::query()->where('pk_evento_funcion_boleto', $ticket->pk_evento_funcion_boleto)->first();

            if ($previous !== null) {
                return $this->outcome(self::ALREADY_SCANNED, $event, $ticket, $previous);
            }

            (new EventosContadorBoletos)->forceFill(array_filter([
                'pk_evento' => $ticket->pk_evento,
                'pk_evento_funcion' => $ticket->pk_evento_funcion,
                'pk_evento_funcion_boleto' => $ticket->pk_evento_funcion_boleto,
                'creacion_pk_usuario' => $userId,
            ], fn ($value) => $value !== null))->save();

            $ticket->forceFill(['escaneado' => 1])->save();

            return $this->outcome(self::REGISTERED, $event, $ticket);
        });
    }

    /**
     * Acepta el folio numérico (con o sin ceros a la izquierda, como en el
     * código de barras impreso) o el código del boleto digital.
     */
    private function find(string $code, ?int $eventId): ?EventosFuncionesBoletos
    {
        $query = EventosFuncionesBoletos::query()
            ->lockForUpdate()
            ->when($eventId !== null, fn ($query) => $query->where('pk_evento', $eventId));

        if (str_contains($code, '-')) {
            return $query->where('codigo_digital', $code)->first();
        }

        $id = ltrim(preg_replace('/^[A-D]|[A-D]$/i', '', $code), '0');

        return ctype_digit($id) ? $query->find((int) $id) : null;
    }

    /**
     * Bonos de acceso (tabla bonos_accesos): folios sin boleto en el sistema
     * que solo se marcan como escaneados.
     */
    private function registerBond(string $code): array
    {
        $bond = BonoAcceso::query()->where('folio', $code)->lockForUpdate()->first();

        if ($bond === null) {
            return $this->outcome(self::NOT_FOUND);
        }

        if ((bool) ($bond->extraviado ?? false)) {
            return $this->outcome(self::LOST, bond: true);
        }

        if ((bool) $bond->escaneado) {
            return $this->outcome(self::ALREADY_SCANNED, bond: true);
        }

        BonoAcceso::query()->where('folio', $code)->update(['escaneado' => true]);

        return $this->outcome(self::REGISTERED, bond: true);
    }

    private function outcome(string $result, ?Eventos $event = null, ?EventosFuncionesBoletos $ticket = null, ?EventosContadorBoletos $previous = null, bool $bond = false): array
    {
        return compact('result', 'event', 'ticket', 'previous', 'bond');
    }
}
