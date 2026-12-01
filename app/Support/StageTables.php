<?php

namespace App\Support;

/**
 * Mesas del mapa (StageMapParser) que se venden completas: el cliente elige la
 * mesa ("M1"), no sus sillas. Al emitir, TicketIssuer::expandTables reparte la
 * mesa en un boleto por silla según eventos_localidades_asientos, igual que
 * deboletox. Las mesas que se venden por silla se eligen silla por silla.
 */
class StageTables
{
    /** Del más fuerte al más débil: así queda la mesa si una de sus sillas está ocupada. */
    private const STATUS_RANK = ['vendido' => 4, 'no_disponible' => 3, 'proceso' => 2, 'en_proceso' => 2, 'mio' => 1];

    /**
     * Mesas completas de la sección: id => ids de sus sillas.
     *
     * @return array<string, list<string>>
     */
    public static function wholeTables(array $section): array
    {
        $tables = [];

        foreach ($section['tables'] ?? [] as $table) {
            if (($table['sale'] ?? 'seat') === 'table' && ($table['seats'] ?? []) !== []) {
                $tables[(string) $table['id']] = array_map('strval', $table['seats']);
            }
        }

        return $tables;
    }

    /**
     * Lo que se puede elegir en la sección: los asientos que no son de una mesa
     * completa y las mesas completas.
     *
     * @return list<string>
     */
    public static function saleUnits(array $section): array
    {
        $whole = self::wholeTables($section);
        $units = [];

        foreach ($section['rows'] ?? [] as $row) {
            foreach ($row['seats'] as $seat) {
                if (! ($seat['selectable'] ?? true)) {
                    continue;
                }

                $units[] = isset($seat['table'], $whole[$seat['table']]) ? (string) $seat['table'] : (string) $seat['id'];
            }
        }

        return array_values(array_unique($units));
    }

    public static function isUnit(array $section, string $unit): bool
    {
        return in_array($unit, self::saleUnits($section), true);
    }

    /**
     * La mesa toma el estado más fuerte entre el suyo (el boleto marcador "M1")
     * y el de sus sillas, y sus sillas lo muestran igual.
     *
     * @param  array<string, string>  $statuses  asiento => vendido | no_disponible | proceso | mio
     * @return array<string, string>
     */
    public static function spreadStatuses(array $section, array $statuses): array
    {
        foreach (self::wholeTables($section) as $tableId => $chairs) {
            $strongest = null;

            foreach ([$tableId, ...$chairs] as $id) {
                $status = $statuses[$id] ?? null;

                if ($status !== null && (self::STATUS_RANK[$status] ?? 0) > (self::STATUS_RANK[$strongest] ?? 0)) {
                    $strongest = $status;
                }
            }

            if ($strongest === null) {
                continue;
            }

            foreach ([$tableId, ...$chairs] as $id) {
                $statuses[$id] = $strongest;
            }
        }

        return $statuses;
    }
}
