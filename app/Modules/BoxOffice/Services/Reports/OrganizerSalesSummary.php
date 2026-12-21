<?php

namespace App\Modules\BoxOffice\Services\Reports;

use App\Modules\BoxOffice\Support\Money;
use App\Modules\Events\Models\Views\EventoVista;
use Illuminate\Support\Carbon;

/**
 * Resumen del reporte general de ventas (EventReportBuilder::general, mismas reglas) en JSON
 * para el tablero de ventas del organizador: totales del evento, de cada función y de cada zona,
 * y lo pagado y disponible como en el inicio de taquilla (DashboardQuery::balances).
 */
class OrganizerSalesSummary
{
    /**
     * @param  list<array<string, mixed>>  $functions  resultado de EventReportBuilder::general
     * @return array<string, mixed>
     */
    public static function from(EventoVista $event, array $functions, float $paid = 0.0): array
    {
        $items = array_map(fn (array $item) => self::function($item), $functions);
        $withCapacity = $items !== [] && collect($functions)->every(fn (array $item) => $item['hasCapacity']);
        $totals = self::totals($items, $withCapacity);

        return [
            'evento' => ['id' => $event->pk_evento, 'nombre' => $event->evento],
            'generado' => Carbon::now(config('boxoffice.timezone'))->toIso8601String(),
            'totales' => $totals + [
                'pagado' => Money::round($paid),
                'disponible' => Money::round($totals['venta'] - $paid),
            ],
            'funciones' => $items,
        ];
    }

    private static function function(array $item): array
    {
        $totals = $item['totals'];

        return [
            'id' => $item['function']->pk_evento_funcion,
            'fecha' => $item['function']->fecha_natural,
            'hora' => $item['function']->hora_natural,
            'aforo' => (int) $totals['capacity'],
            'vendidos' => (int) $item['sold'],
            'cortesias' => (int) $item['courtesies'],
            'reservados' => (int) $item['reserved'],
            'personas' => (int) $item['people'],
            'usados' => (int) $totals['used'],
            'disponibles' => (int) $totals['available'],
            'venta' => Money::round((float) $totals['saleAmount']),
            'por_vender' => Money::round((float) $totals['pendingAmount']),
            'porcentaje' => $item['hasCapacity'] ? self::percentage((int) $totals['used'], (int) $totals['capacity']) : null,
            'zonas' => array_map(fn (array $line) => [
                'zona' => $line['locality'],
                'precio' => Money::round((float) $line['price']),
                'aforo' => (int) ($line['capacity'] ?: $line['sold']),
                'vendidos' => (int) $line['sold'],
                'cortesias' => (int) $line['courtesies'],
                'reservados' => (int) $line['blocked'],
                'usados' => (int) $line['used'],
                'disponibles' => (int) $line['available'],
                'venta' => Money::round((float) $line['saleAmount']),
                'por_vender' => Money::round((float) $line['pendingAmount']),
                'porcentaje' => $item['hasCapacity'] ? round((float) $line['percentage'], 2) : null,
            ], $item['lines']),
        ];
    }

    private static function totals(array $items, bool $withCapacity): array
    {
        $sum = fn (string $key) => collect($items)->sum($key);
        $capacity = (int) $sum('aforo');
        $used = (int) $sum('usados');

        return [
            'funciones' => count($items),
            'aforo' => $capacity,
            'vendidos' => (int) $sum('vendidos'),
            'cortesias' => (int) $sum('cortesias'),
            'reservados' => (int) $sum('reservados'),
            'personas' => (int) $sum('personas'),
            'usados' => $used,
            'disponibles' => (int) $sum('disponibles'),
            'venta' => Money::round((float) $sum('venta')),
            'por_vender' => Money::round((float) $sum('por_vender')),
            'porcentaje' => $withCapacity ? self::percentage($used, $capacity) : null,
        ];
    }

    private static function percentage(int $used, int $capacity): ?float
    {
        return $capacity > 0 ? round($used * 100 / $capacity, 2) : null;
    }
}
