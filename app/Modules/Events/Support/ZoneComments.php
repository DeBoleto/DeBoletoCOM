<?php

namespace App\Modules\Events\Support;

use App\Modules\Events\Models\EventosLocalidades;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Comentario de cada zona (eventos_localidades.descripcion, el "Comentario" de
 * la zona en deboletoadmin) para el detalle del evento. Viene en el detalle de
 * Redis (`comentario` de cada zona, lo escribe deboletoadmin); si el detalle
 * no lo trae (lo escribió el organizador o es anterior al campo) se lee de MySQL.
 */
class ZoneComments
{
    /**
     * @param  array<int, mixed>  $zones  Zonas del detalle de Redis.
     * @return array<int, string> Comentario por id de zona; sin las zonas que no tienen.
     */
    public static function for(array $zones): array
    {
        $zones = array_values(array_filter($zones, fn ($zone) => is_array($zone) && isset($zone['id'])));

        if ($zones === []) {
            return [];
        }

        $comments = collect($zones)->every(fn (array $zone) => array_key_exists('comentario', $zone))
            ? collect($zones)->mapWithKeys(fn (array $zone) => [(int) $zone['id'] => $zone['comentario']])
            : self::stored(array_map(fn (array $zone) => (int) $zone['id'], $zones));

        return $comments
            ->map(fn ($comment) => trim((string) $comment))
            ->filter(fn (string $comment) => $comment !== '')
            ->all();
    }

    private static function stored(array $ids): Collection
    {
        try {
            return EventosLocalidades::query()->whereIn('pk_evento_localidad', $ids)->pluck('descripcion', 'pk_evento_localidad');
        } catch (Throwable $e) {
            report($e);

            return collect();
        }
    }
}
