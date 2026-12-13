<?php

namespace App\Modules\Events\Support;

use App\Modules\BoxOffice\Models\PuntosVentas;
use Illuminate\Support\Facades\Cache;

/**
 * Puntos de venta físicos asignados a un evento (puntos_ventas) para la
 * página del evento: lugar, dirección y horario de atención.
 */
class EventSalesPoints
{
    private const CACHE_SECONDS = 60;

    /**
     * @return list<array{name: string, address: string, hours: string}>
     */
    public static function for(int $eventId): array
    {
        return Cache::remember("event_sales_points:{$eventId}", self::CACHE_SECONDS, fn () => rescue(
            fn () => PuntosVentas::query()
                ->where('pk_evento', $eventId)
                ->orderBy('pk_punto_venta')
                ->get(['lugar_compra', 'direccion', 'horario1', 'horario2'])
                ->map(fn (PuntosVentas $point) => [
                    'name' => trim((string) $point->lugar_compra),
                    'address' => trim((string) $point->direccion),
                    'hours' => implode(' - ', array_filter([trim((string) $point->horario1), trim((string) $point->horario2)], fn (string $value) => $value !== '')),
                ])
                ->filter(fn (array $point) => $point['name'] !== '')
                ->values()
                ->all(),
            [],
        ));
    }
}
