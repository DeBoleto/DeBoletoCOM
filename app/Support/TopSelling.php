<?php

namespace App\Support;

/**
 * Top de ventas del día anterior. deboletoadmin calcula cada día la posición
 * de cada evento por recaudación de ayer y la deja en `orden_recaudacion` de
 * eventos_activos_app (1 = el que más vendió; null si no vendió).
 */
class TopSelling
{
    public const LIMIT = 10;

    /**
     * Eventos con posición, del más vendido al menos vendido.
     *
     * @param  array<int, mixed>  $events
     * @return list<array<string, mixed>>
     */
    public static function top(array $events, int $limit = self::LIMIT): array
    {
        return collect($events)
            ->filter(fn ($event) => self::rank($event) !== null)
            ->sortBy(fn ($event) => self::rank($event))
            ->take($limit)
            ->values()
            ->all();
    }

    public static function rank(mixed $event): ?int
    {
        $rank = is_array($event) ? ($event['orden_recaudacion'] ?? null) : null;

        return is_numeric($rank) && (int) $rank > 0 ? (int) $rank : null;
    }
}
