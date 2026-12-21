<?php

namespace App\Modules\Events\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Búsqueda de lugares (Photon) y dirección de un punto (Nominatim) para el editor de ubicación
 * del evento (`resources/js/ubicacion/ubicacion-editor.js`). Misma normalización que
 * `services/geocodificacion.py` de deboletoadmin y el organizador.
 */
class EventGeocoder
{
    public const MEXICO_BBOX = '-118.6,14.3,-86.5,32.8';

    private const CACHE_SECONDS = 86400;

    private const NAMELESS = ['highway', 'place', 'boundary', 'landuse', 'natural', 'waterway', 'railway'];

    /**
     * @return list<array<string, mixed>>
     */
    public function search(string $query, ?float $latitude = null, ?float $longitude = null): array
    {
        $query = mb_substr(self::text($query), 0, 120);

        if (mb_strlen($query) < 3) {
            return [];
        }

        $params = ['q' => $query, 'limit' => 6, 'lang' => 'default', 'bbox' => self::MEXICO_BBOX];

        if ($latitude !== null && $longitude !== null) {
            $params += ['lat' => round($latitude, 2), 'lon' => round($longitude, 2)];
        }

        return Cache::remember('geocoder:search:'.sha1(json_encode($params)), self::CACHE_SECONDS, function () use ($params) {
            $features = $this->get(config('services.geocoder.search_url'), $params)['features'] ?? [];

            return array_values(array_filter(
                array_map(fn ($feature) => self::fromPhoton((array) $feature), $features),
                fn (array $location) => $location['latitud'] !== null && $location['longitud'] !== null,
            ));
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function reverse(float $latitude, float $longitude): ?array
    {
        $latitude = round($latitude, 5);
        $longitude = round($longitude, 5);

        return Cache::remember("geocoder:reverse:{$latitude}:{$longitude}", self::CACHE_SECONDS, function () use ($latitude, $longitude) {
            $this->waitNominatimTurn();
            $data = $this->get(config('services.geocoder.reverse_url'), [
                'lat' => $latitude,
                'lon' => $longitude,
                'format' => 'jsonv2',
                'addressdetails' => 1,
                'zoom' => 18,
                'accept-language' => 'es',
            ]);

            if (isset($data['error'])) {
                return null;
            }

            return ['latitud' => $latitude, 'longitud' => $longitude] + self::fromNominatim($data);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromPhoton(array $feature): array
    {
        $p = (array) ($feature['properties'] ?? []);
        $coordinates = (array) ($feature['geometry']['coordinates'] ?? []);
        $isStreet = ($p['osm_key'] ?? null) === 'highway';
        $nameless = in_array($p['osm_key'] ?? null, self::NAMELESS, true)
            || in_array($p['type'] ?? null, ['street', 'city', 'district', 'county', 'state'], true);

        return self::location(
            place: $nameless ? '' : self::text($p['name'] ?? ''),
            street: self::text($p['street'] ?? '') ?: ($isStreet ? self::text($p['name'] ?? '') : ''),
            number: self::text($p['housenumber'] ?? ''),
            neighborhood: self::first($p, ['district', 'locality']),
            postcode: self::text($p['postcode'] ?? ''),
            locality: self::text($p['city'] ?? ''),
            municipality: self::text($p['county'] ?? ''),
            state: self::text($p['state'] ?? ''),
            latitude: isset($coordinates[1]) && is_numeric($coordinates[1]) ? (float) $coordinates[1] : null,
            longitude: isset($coordinates[0]) && is_numeric($coordinates[0]) ? (float) $coordinates[0] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromNominatim(array $data): array
    {
        $a = (array) ($data['address'] ?? []);

        return self::location(
            place: in_array($data['category'] ?? null, self::NAMELESS, true) ? '' : self::text($data['name'] ?? ''),
            street: self::text($a['road'] ?? ''),
            number: self::text($a['house_number'] ?? ''),
            neighborhood: self::first($a, ['suburb', 'neighbourhood', 'quarter', 'city_district']),
            postcode: self::text($a['postcode'] ?? ''),
            locality: self::first($a, ['city', 'town', 'village', 'hamlet', 'municipality']),
            municipality: self::first($a, ['county', 'municipality']),
            state: self::text($a['state'] ?? ''),
            latitude: is_numeric($data['lat'] ?? null) ? (float) $data['lat'] : null,
            longitude: is_numeric($data['lon'] ?? null) ? (float) $data['lon'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function location(string $place, string $street, string $number, string $neighborhood, string $postcode, string $locality, string $municipality, string $state, ?float $latitude, ?float $longitude): array
    {
        $line = implode(' ', array_filter([$street, $number]));
        $address = implode(', ', array_filter([$line, $neighborhood, $postcode !== '' ? "C.P. {$postcode}" : '']));
        $locality = $locality !== '' ? $locality : $municipality;

        return [
            'lugar' => $place,
            'direccion' => $address,
            'localidad' => $locality,
            'municipio' => $municipality,
            'estado' => $state,
            'latitud' => $latitude,
            'longitud' => $longitude,
            'etiqueta' => implode(', ', array_filter([$address, $locality, $municipality !== $locality ? $municipality : '', $state])),
        ];
    }

    private function get(string $url, array $params): array
    {
        try {
            return (array) Http::timeout(6)
                ->withHeaders(['User-Agent' => config('services.geocoder.user_agent'), 'Accept' => 'application/json'])
                ->get($url, $params)
                ->throw()
                ->json();
        } catch (ConnectionException|RequestException $e) {
            throw new RuntimeException('Geocoder unavailable: '.$e->getMessage(), previous: $e);
        }
    }

    private function waitNominatimTurn(): void
    {
        for ($i = 0; $i < 10; $i++) {
            if (Cache::add('geocoder:nominatim:turn', 1, 1)) {
                return;
            }

            usleep(200_000);
        }
    }

    private static function first(array $data, array $keys): string
    {
        foreach ($keys as $key) {
            if (($value = self::text($data[$key] ?? '')) !== '') {
                return $value;
            }
        }

        return '';
    }

    private static function text(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }
}
