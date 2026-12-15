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
    private const AISLE_FACTOR = 1.6;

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
            $seats = $line['seats'];
            $touching = self::neighbourTest($seats);
            $state = fn (?array $seat) => match (true) {
                $seat === null || ! ($seat['selectable'] ?? true) => 'edge',
                isset($chosen[(string) $seat['id']]) => 'chosen',
                isset($taken[(string) $seat['id']]) => 'taken',
                default => 'open',
            };

            foreach ($seats as $i => $seat) {
                if ($state($seat) !== 'open') {
                    continue;
                }

                $left = $seats[$i - 1] ?? null;
                $right = $seats[$i + 1] ?? null;
                $sides = [
                    $state($left !== null && $touching($left, $seat) ? $left : null),
                    $state($right !== null && $touching($seat, $right) ? $right : null),
                ];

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
     * Filas a revisar: solo las horizontales, ordenadas por su columna (x). Las
     * verticales y las sillas de una mesa no aplican.
     *
     * @return list<array{fila: string, seats: list<array>}>
     */
    public static function lines(array $rows): array
    {
        $lines = [];

        foreach ($rows as $row) {
            if (isset($row['table']) || ($row['orientation'] ?? 'horizontal') === 'vertical') {
                continue;
            }

            $seats = array_values($row['seats']);
            usort($seats, fn (array $a, array $b) => [$a['x'], $a['px'] ?? 0] <=> [$b['x'], $b['px'] ?? 0]);

            $lines[] = ['fila' => (string) $row['fila'], 'seats' => $seats];
        }

        return $lines;
    }

    /**
     * Si dos asientos seguidos de la fila están pegados. Las filas curvas o en V
     * traen su posición exacta (px/py) y sus celdas pueden saltarse una columna:
     * ahí solo es pasillo una separación mucho mayor que la normal de la fila.
     * Igual que `seatGap.js` en el navegador.
     */
    private static function neighbourTest(array $seats): \Closure
    {
        $placed = count($seats) > 1 && collect($seats)->every(
            fn (array $seat) => is_numeric($seat['px'] ?? null) && is_numeric($seat['py'] ?? null),
        );

        if (! $placed) {
            return fn (array $a, array $b) => $b['x'] - $a['x'] === 1;
        }

        $distance = fn (array $a, array $b) => hypot($b['px'] - $a['px'], $b['py'] - $a['py']);
        $steps = [];

        for ($i = 1; $i < count($seats); $i++) {
            $steps[] = $distance($seats[$i - 1], $seats[$i]);
        }

        sort($steps);
        $usual = $steps[intdiv(count($steps) - 1, 2)];

        return fn (array $a, array $b) => $distance($a, $b) <= $usual * self::AISLE_FACTOR;
    }
}
