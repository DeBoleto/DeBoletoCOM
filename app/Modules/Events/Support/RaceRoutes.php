<?php

namespace App\Modules\Events\Support;

use App\Modules\Events\Models\EventosRutas;
use Illuminate\Support\Facades\Cache;

/**
 * Rutas de una carrera para la página del evento: una por distancia, con su
 * trazo de una vuelta ([lng, lat]) y sus marcadores. Las que no tienen al
 * menos dos puntos válidos se omiten.
 */
class RaceRoutes
{
    public const POINT_TYPES = ['salida', 'meta', 'salida_meta', 'hidratacion', 'medico', 'bano', 'interes'];

    private const CACHE_SECONDS = 60;

    /**
     * @return list<array{id: int, name: string, zoneId: int|null, laps: int, color: string, distance: int, path: list<array{0: float, 1: float}>, points: list<array<string, mixed>>}>
     */
    public static function for(int $eventId): array
    {
        return Cache::remember("race_routes:{$eventId}", self::CACHE_SECONDS, fn () => rescue(
            fn () => EventosRutas::query()
                ->where('pk_evento', $eventId)
                ->where('eliminado', 0)
                ->orderBy('orden')
                ->orderBy('pk_evento_ruta')
                ->get()
                ->map(fn (EventosRutas $route) => self::present($route))
                ->filter()
                ->values()
                ->all(),
            [],
        ));
    }

    public static function forget(int $eventId): void
    {
        Cache::forget("race_routes:{$eventId}");
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function present(EventosRutas $route): ?array
    {
        $path = array_values(array_filter(array_map(self::coordinate(...), (array) $route->trazo)));

        if (count($path) < 2) {
            return null;
        }

        $points = array_values(array_filter(array_map(function ($point) {
            if (! is_array($point) || ! in_array($point['tipo'] ?? null, self::POINT_TYPES, true)) {
                return null;
            }

            $coordinate = self::coordinate([$point['lng'] ?? null, $point['lat'] ?? null]);

            return $coordinate ? [
                'type' => $point['tipo'],
                'name' => mb_substr(trim((string) ($point['nombre'] ?? '')), 0, 60),
                'lng' => $coordinate[0],
                'lat' => $coordinate[1],
            ] : null;
        }, (array) $route->puntos)));

        return [
            'id' => (int) $route->pk_evento_ruta,
            'name' => trim($route->nombre),
            'zoneId' => $route->pk_evento_localidad,
            'laps' => max(1, min(20, $route->vueltas)),
            'color' => preg_match('/^#[0-9a-f]{6}$/i', $route->color) ? $route->color : '#f5b82e',
            'distance' => $route->distancia_m,
            'path' => $path,
            'points' => $points,
        ];
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private static function coordinate(mixed $pair): ?array
    {
        if (! is_array($pair) || ! is_numeric($pair[0] ?? null) || ! is_numeric($pair[1] ?? null)) {
            return null;
        }

        [$lng, $lat] = [round((float) $pair[0], 6), round((float) $pair[1], 6)];

        return abs($lng) <= 180 && abs($lat) <= 90 ? [$lng, $lat] : null;
    }
}
