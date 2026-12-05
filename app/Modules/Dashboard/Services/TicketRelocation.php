<?php

namespace App\Modules\Dashboard\Services;

use App\Modules\BoxOffice\Exceptions\SeatsUnavailableException;
use App\Modules\BoxOffice\Services\Checkout\BoxOfficeSeatHolds;
use App\Modules\BoxOffice\Services\Checkout\CheckoutState;
use App\Modules\BoxOffice\Services\Checkout\SeatAvailability;
use App\Modules\BoxOffice\Services\Checkout\TicketLine;
use App\Modules\Checkout\Services\SeatUpdates;
use App\Modules\Events\Models\EventosLocalidades;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Models\BoletosCanjeados;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reubica boletos vendidos de un folio a otros asientos de la misma función.
 * El boleto conserva su folio y su compra; cambia de zona y asiento, recibe un
 * código nuevo (el impreso anterior deja de servir) y se puede reimprimir.
 */
class TicketRelocation
{
    public const KEEP_PRICE = 'conservar';

    public const NEW_PRICE = 'nueva-zona';

    public function __construct(
        private readonly SeatAvailability $availability,
        private readonly BoxOfficeSeatHolds $holds,
        private readonly SeatUpdates $updates,
    ) {}

    /**
     * Motivo por el que un boleto no se puede reubicar, o null si sí se puede.
     */
    public function blockedReason(EventosFuncionesBoletos $ticket): ?string
    {
        $status = TicketStatus::tryFrom((int) $ticket->pk_evento_funcion_boleto_status);

        return match (true) {
            (bool) $ticket->ocultar, $status === null || ! $status->isTaken() => 'El boleto está cancelado o no está vendido.',
            (bool) $ticket->getAttribute('escaneado') => 'El boleto ya se escaneó en el acceso.',
            $this->wasExchanged($ticket) => 'El boleto ya se cambió por otro.',
            default => null,
        };
    }

    /**
     * @param  Collection<int, EventosFuncionesBoletos>  $tickets  En el orden en que reciben los asientos.
     * @param  list<string>  $seats  Asientos nuevos (o "NA_NA" en zonas sin numerar), uno por boleto.
     * @return list<array<string, mixed>> Lo que cambió en cada boleto.
     *
     * @throws SeatsUnavailableException
     */
    public function relocate(
        int $eventId,
        int $functionId,
        Collection $tickets,
        int $localityId,
        ?int $sectionCapacity,
        array $seats,
        string $priceMode,
        string $reason,
        Usuarios $actor,
    ): array {
        $changes = DB::transaction(function () use ($eventId, $functionId, $tickets, $localityId, $sectionCapacity, $seats, $priceMode, $reason, $actor) {
            $locked = EventosFuncionesBoletos::query()
                ->whereKey($tickets->pluck('pk_evento_funcion_boleto'))
                ->lockForUpdate()
                ->get()
                ->keyBy('pk_evento_funcion_boleto');

            $locality = EventosLocalidades::query()
                ->whereKey($localityId)
                ->where('pk_evento', $eventId)
                ->lockForUpdate()
                ->first();

            if ($locality === null || $locked->count() !== $tickets->count() || count($seats) !== $tickets->count()) {
                throw new SeatsUnavailableException('La selección cambió; vuelve a elegir los boletos.');
            }

            foreach ($locked as $ticket) {
                if ((int) $ticket->pk_evento_funcion !== $functionId || ($blocked = $this->blockedReason($ticket)) !== null) {
                    throw new SeatsUnavailableException("Boleto {$ticket->pk_evento_funcion_boleto}: ".($blocked ?? 'pertenece a otra función.'));
                }
            }

            $lines = array_values(array_map(
                fn (string $seat, int $index) => new TicketLine(
                    $locality->pk_evento_localidad,
                    $locality->evento_localidad,
                    $seat === 'NA_NA' ? 'NA_NA'.$index : $seat,
                    (float) $locality->precio,
                ),
                $seats,
                array_keys($seats),
            ));

            $state = new CheckoutState($eventId, $functionId, PaymentType::Courtesy, $lines, $locality->pk_evento_localidad, null, $sectionCapacity);

            if (! $this->availability->isAvailable($state)) {
                throw new SeatsUnavailableException;
            }

            $this->holds->claimState($state, collect([$locality->pk_evento_localidad => $locality]));

            $localityNames = EventosLocalidades::query()
                ->whereKey($locked->pluck('pk_evento_localidad')->unique())
                ->pluck('evento_localidad', 'pk_evento_localidad');

            $changes = [];

            foreach ($tickets->values() as $index => $original) {
                $ticket = $locked->get($original->pk_evento_funcion_boleto);
                $line = $lines[$index];
                $oldPrice = (float) $ticket->precio;
                $newPrice = $priceMode === self::NEW_PRICE && ! $ticket->cortesia ? (float) $locality->precio : $oldPrice;

                $change = [
                    'boleto' => (int) $ticket->pk_evento_funcion_boleto,
                    'compra' => (int) $ticket->pk_evento_compra,
                    'zona_anterior' => $localityNames->get($ticket->pk_evento_localidad),
                    'asiento_anterior' => $ticket->asiento,
                    'zona_nueva' => $locality->evento_localidad,
                    'asiento_nuevo' => $line->seat,
                    'precio_anterior' => $oldPrice,
                    'precio_nuevo' => $newPrice,
                    'diferencia' => round($newPrice - $oldPrice, 2),
                ];

                $ticket->forceFill([
                    'pk_evento_localidad' => $locality->pk_evento_localidad,
                    'pk_evento_localidad_especiales' => null,
                    'asiento' => $line->seat,
                    'precio' => $newPrice,
                    'codigo' => bin2hex(random_bytes(16)),
                    'impresion' => 0,
                ])->save();

                activity('boletos')
                    ->causedBy($actor)
                    ->withProperties($change + ['precio' => $priceMode, 'motivo' => $reason])
                    ->event('BOLETO_REUBICADO')
                    ->log("Reubicó el boleto {$change['boleto']} de {$change['zona_anterior']} {$change['asiento_anterior']} a {$change['zona_nueva']} {$change['asiento_nuevo']}");

                $changes[] = $change;
            }

            $this->updates->changed($functionId);

            return $changes;
        });

        $this->holds->releaseAll();

        return $changes;
    }

    private function wasExchanged(EventosFuncionesBoletos $ticket): bool
    {
        if ((int) $ticket->pk_evento_funcion_boleto_status === TicketStatus::Replaced->value) {
            return true;
        }

        return BoletosCanjeados::query()->where('folio_boleto_anterior', $ticket->pk_evento_funcion_boleto)->exists();
    }
}
