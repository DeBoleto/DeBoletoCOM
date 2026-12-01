<?php

namespace App\Modules\BoxOffice\Services\Checkout;

use App\Modules\Events\Models\EventosLocalidades;
use Illuminate\Validation\ValidationException;

/**
 * No se puede dejar un solo asiento libre entre dos asientos elegidos de la
 * misma fila, entre uno elegido y uno apartado o vendido, ni a la orilla de la
 * fila junto a uno elegido (aunque se elija un solo asiento): se piden asientos
 * pegados. Las filas verticales se escriben como una <row> por asiento con la
 * misma fila y columna, así que se juntan y se revisan de arriba a abajo. Solo
 * aplica a la venta en línea; la taquilla y el dashboard no la validan.
 */
class SeatGapRule
{
    public function __construct(private readonly SaleCatalog $catalog) {}

    /**
     * @param  array{locality: EventosLocalidades, section: array, seats: list<string>}  $resolved
     * @param  list<string>  $alsoTaken  Asientos ocupados que no están vendidos (apartados por otros).
     *
     * @throws ValidationException
     */
    public function ensure(int $eventId, int $functionId, array $resolved, array $alsoTaken = []): void
    {
        if ($resolved['section']['capacity'] !== null) {
            return;
        }

        $chosen = array_flip(array_map('strval', $resolved['seats']));

        if ($chosen === []) {
            return;
        }

        $taken = $this->catalog->seatStatuses($eventId, $functionId, $resolved['locality']->pk_evento_localidad)
            + array_flip(array_map('strval', $alsoTaken));

        foreach (self::lines($resolved['section']['rows']) as $line) {
            $byPosition = collect($line['seats'])->keyBy($line['axis']);
            $state = fn (?array $seat) => match (true) {
                $seat === null || ! ($seat['selectable'] ?? true) => 'edge',
                isset($chosen[(string) $seat['id']]) => 'chosen',
                isset($taken[(string) $seat['id']]) => 'taken',
                default => 'open',
            };

            foreach ($line['seats'] as $seat) {
                if ($state($seat) !== 'open') {
                    continue;
                }

                $position = $seat[$line['axis']];
                $sides = [$state($byPosition->get($position - 1)), $state($byPosition->get($position + 1))];

                if (! in_array('chosen', $sides, true) || in_array('open', $sides, true)) {
                    continue;
                }

                $where = "el asiento {$seat['id']} de la fila {$line['fila']}";

                throw ValidationException::withMessages(['asientos' => match (true) {
                    $sides === ['chosen', 'chosen'] => "Selecciona asientos pegados: quedó libre {$where} entre dos de los asientos elegidos.",
                    in_array('taken', $sides, true) => "Selecciona asientos pegados: quedó libre {$where} entre los asientos elegidos y uno ocupado.",
                    default => "Selecciona asientos pegados: quedó libre {$where} a la orilla, junto a los asientos elegidos.",
                }]);
            }
        }
    }

    /**
     * Filas a revisar: cada fila horizontal por su columna (x) y cada fila
     * vertical, armada con sus <row> de un asiento, por su renglón (y).
     *
     * @return list<array{fila: string, axis: 'x'|'y', seats: list<array>}>
     */
    public static function lines(array $rows): array
    {
        $lines = [];
        $vertical = [];

        foreach ($rows as $row) {
            // Las sillas de una mesa no son una fila: no aplica lo de no dejar huecos.
            if (isset($row['table'])) {
                continue;
            }

            if (($row['orientation'] ?? 'horizontal') !== 'vertical') {
                $lines[] = ['fila' => (string) $row['fila'], 'axis' => 'x', 'seats' => $row['seats']];

                continue;
            }

            foreach ($row['seats'] as $seat) {
                $key = $row['fila'].'|'.$seat['x'];
                $vertical[$key] ??= ['fila' => (string) $row['fila'], 'axis' => 'y', 'seats' => []];
                $vertical[$key]['seats'][] = ['y' => (int) $row['y']] + $seat;
            }
        }

        return [...$lines, ...array_values($vertical)];
    }
}
