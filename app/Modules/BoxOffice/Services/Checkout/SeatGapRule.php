<?php

namespace App\Modules\BoxOffice\Services\Checkout;

use App\Modules\Events\Models\EventosLocalidades;
use Illuminate\Validation\ValidationException;

/**
 * No se puede dejar un solo asiento libre entre dos asientos elegidos de la
 * misma fila, entre uno elegido y uno apartado o vendido, ni a la orilla de la
 * fila junto a uno elegido (aunque se elija un solo asiento): se piden asientos
 * pegados. Las filas verticales no se revisan. Solo aplica a la venta en línea;
 * la taquilla y el dashboard no la validan.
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
     * Filas a revisar: solo las horizontales, por su columna (x). Las verticales
     * y las sillas de una mesa no aplican.
     *
     * @return list<array{fila: string, axis: 'x', seats: list<array>}>
     */
    public static function lines(array $rows): array
    {
        $lines = [];

        foreach ($rows as $row) {
            if (isset($row['table']) || ($row['orientation'] ?? 'horizontal') === 'vertical') {
                continue;
            }

            $lines[] = ['fila' => (string) $row['fila'], 'axis' => 'x', 'seats' => $row['seats']];
        }

        return $lines;
    }
}
