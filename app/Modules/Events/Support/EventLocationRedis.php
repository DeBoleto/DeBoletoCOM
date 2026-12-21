<?php

namespace App\Modules\Events\Support;

use Illuminate\Support\Facades\Redis;

/**
 * Lleva la ubicación editada en el admin a las llaves de Redis del sitio (las escriben
 * deboletoadmin y el organizador): todo `detalle_evento:{slug}` y solo el lugar de
 * `eventos_activos_app`. Los listados siguen con la ciudad, el estado y las coordenadas del
 * escenario, con los que se ordenan el carrusel y "Cerca de ti" (`ubicacion_listado` en
 * `services/evento_lugar.py`).
 */
class EventLocationRedis
{
    public static function refresh(int $eventId, string $slug, EventLocation $location): void
    {
        rescue(function () use ($eventId, $slug, $location) {
            if ($slug !== '') {
                self::refreshDetail("detalle_evento:{$slug}", $location);
            }

            self::refreshListing('eventos_activos_app', $eventId, $location);
        });
    }

    private static function refreshDetail(string $key, EventLocation $location): void
    {
        $detail = json_decode((string) Redis::get($key), true);

        if (! is_array($detail)) {
            return;
        }

        $json = json_encode(array_merge($detail, [
            'lugar' => $location->place,
            'escenario' => $location->venue,
            'direccion' => $location->address,
            'ciudad' => $location->locality,
            'municipio' => $location->municipality,
            'estado' => $location->state,
            'latitud' => $location->latitude,
            'longitud' => $location->longitude,
        ]), JSON_UNESCAPED_UNICODE);

        $ttl = (int) Redis::ttl($key);
        $ttl > 0 ? Redis::setex($key, $ttl, $json) : Redis::set($key, $json);
    }

    private static function refreshListing(string $key, int $eventId, EventLocation $location): void
    {
        $items = json_decode((string) Redis::get($key), true);

        if (! is_array($items)) {
            return;
        }

        $changed = false;

        foreach ($items as $index => $item) {
            if (! is_array($item) || (int) ($item['id'] ?? 0) !== $eventId) {
                continue;
            }

            if (! array_key_exists('escenario', $item)) {
                continue;
            }

            $items[$index]['escenario'] = $location->place;
            $changed = true;
        }

        if ($changed) {
            Redis::set($key, json_encode(array_values($items), JSON_UNESCAPED_UNICODE));
        }
    }
}
