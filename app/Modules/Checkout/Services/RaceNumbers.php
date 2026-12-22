<?php

namespace App\Modules\Checkout\Services;

use App\Modules\Events\Models\Eventos;
use App\Modules\Events\Models\EventosCarreraNumeracion;
use Illuminate\Support\Facades\DB;

/**
 * Números de corredor (evento_boleto_carrera.num_participante) según los
 * rangos de la carrera en eventos_carrera_numeracion: cada corredor nuevo
 * recibe el menor número libre, llenando los rangos en orden (1..250 y, al
 * acabarse, 500..750). Sin rangos se numera desde el 1. deboletoadmin revisa y
 * reenumera en orden de registro (apps/catalogos/functions/numeracion.py).
 */
class RaceNumbers
{
    /**
     * Siguientes $count números libres del evento, o null para los que ya no
     * caben en los rangos. Sin rangos, el menor número libre desde el 1. Se
     * llama dentro de la transacción que guarda a los corredores: bloquea el
     * evento para que dos compras no tomen el mismo número.
     *
     * @return list<int|null>
     */
    public function next(int $eventId, int $count): array
    {
        if ($count <= 0) {
            return [];
        }

        $ranges = EventosCarreraNumeracion::query()
            ->where('pk_evento', $eventId)
            ->where('eliminado', 0)
            ->orderBy('numero_inicial')
            ->get(['numero_inicial', 'numero_final']);

        if ($ranges->isEmpty()) {
            $ranges = collect([(object) ['numero_inicial' => 1, 'numero_final' => null]]);
        }

        Eventos::query()->whereKey($eventId)->lockForUpdate()->first();

        $used = array_flip(
            DB::table('evento_boleto_carrera as r')
                ->join('eventos_compras as c', 'c.pk_evento_compra', '=', 'r.pk_evento_compra')
                ->where('c.pk_evento', $eventId)
                ->whereNotNull('r.num_participante')
                ->pluck('r.num_participante')
                ->map(fn ($number) => (int) $number)
                ->all()
        );

        $numbers = [];

        foreach ($ranges as $range) {
            $last = $range->numero_final ?? PHP_INT_MAX;

            for ($number = $range->numero_inicial; $number <= $last && count($numbers) < $count; $number++) {
                if (! isset($used[$number])) {
                    $numbers[] = $number;
                }
            }

            if (count($numbers) === $count) {
                break;
            }
        }

        return array_pad($numbers, $count, null);
    }
}
