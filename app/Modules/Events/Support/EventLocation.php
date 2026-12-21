<?php

namespace App\Modules\Events\Support;

use App\Modules\Events\Models\Views\EventoVista;
use Illuminate\Support\Facades\DB;

/**
 * Ubicación del evento que se muestra en el sitio, el checkout, los boletos y la taquilla.
 *
 * Es la del evento (`eventos.ubicacion_*`, tomada del mapa en el organizador, deboletoadmin o el
 * admin) y cada dato vacío usa el del escenario; misma regla que `services/evento_lugar.py` en
 * deboletoadmin y el organizador.
 */
final class EventLocation
{
    public const COLUMNS = [
        'ubicacion_lugar',
        'ubicacion_direccion',
        'ubicacion_localidad',
        'ubicacion_municipio',
        'ubicacion_estado',
        'ubicacion_latitud',
        'ubicacion_longitud',
    ];

    public function __construct(
        public readonly string $place,
        public readonly ?string $ownPlace,
        public readonly string $venue,
        public readonly string $address,
        public readonly string $locality,
        public readonly string $municipality,
        public readonly string $state,
        public readonly ?float $latitude,
        public readonly ?float $longitude,
    ) {}

    public static function for(EventoVista $event, ?array $row = null): self
    {
        $row ??= self::rowFor($event);

        return self::resolve($row, [
            'escenario' => $event->escenario,
            'direccion_evento' => $event->direccion_evento,
            'direccion' => $event->direccion,
            'ciudad' => $event->ciudad,
            'estado' => $event->estado,
            'latitud' => $row['latitud'] ?? null,
            'longitud' => $row['longitud'] ?? null,
        ]);
    }

    /**
     * Columnas `ubicacion_*` del evento y, si no tiene coordenadas propias, las del escenario.
     *
     * @return array<string, mixed>
     */
    public static function rowFor(EventoVista $event): array
    {
        $row = rescue(fn () => (array) (DB::table('eventos')
            ->where('pk_evento', $event->pk_evento)
            ->first(self::COLUMNS) ?? []), [], false);

        if (self::coordinates($row['ubicacion_latitud'] ?? null, $row['ubicacion_longitud'] ?? null) === null) {
            $row += rescue(fn () => (array) (DB::table('escenarios')
                ->where('pk_escenario', $event->getAttribute('pk_escenario'))
                ->first(['latitud', 'longitud']) ?? []), [], false);
        }

        return $row;
    }

    /**
     * Ubicación de varios eventos de un listado: una consulta a `eventos` y otra a `escenarios`
     * para las coordenadas de los que no tienen propias.
     *
     * @param  iterable<object>  $events  filas con pk_evento, escenario, ciudad, estado y opcionalmente direccion/direccion_evento
     * @return array<int, self>
     */
    public static function many(iterable $events): array
    {
        $events = collect($events);
        $own = rescue(fn () => DB::table('eventos')
            ->whereIn('pk_evento', $events->pluck('pk_evento')->map(fn ($id) => (int) $id)->all())
            ->get(['pk_evento', 'pk_escenario', ...self::COLUMNS])
            ->keyBy('pk_evento')
            ->map(fn ($row) => (array) $row)
            ->all(), [], false);

        $venueIds = collect($own)
            ->filter(fn (array $row) => self::coordinates($row['ubicacion_latitud'] ?? null, $row['ubicacion_longitud'] ?? null) === null)
            ->pluck('pk_escenario')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $venues = $venueIds === [] ? [] : rescue(fn () => DB::table('escenarios')
            ->whereIn('pk_escenario', $venueIds)
            ->get(['pk_escenario', 'latitud', 'longitud'])
            ->keyBy('pk_escenario')
            ->all(), [], false);

        return $events->mapWithKeys(function ($event) use ($own, $venues) {
            $row = $own[(int) $event->pk_evento] ?? [];
            $venue = $venues[(int) ($row['pk_escenario'] ?? $event->pk_escenario ?? 0)] ?? null;

            return [(int) $event->pk_evento => self::resolve($row, [
                'escenario' => $event->escenario ?? null,
                'direccion_evento' => $event->direccion_evento ?? null,
                'direccion' => $event->direccion ?? null,
                'ciudad' => $event->ciudad ?? null,
                'estado' => $event->estado ?? null,
                'latitud' => $venue->latitud ?? null,
                'longitud' => $venue->longitud ?? null,
            ])];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $own  columnas `ubicacion_*` del evento
     * @param  array<string, mixed>  $venue  escenario, direccion_evento, direccion, ciudad, estado, latitud, longitud
     */
    public static function resolve(array $own, array $venue): self
    {
        $ownPlace = self::text($own['ubicacion_lugar'] ?? null) ?: self::text($venue['direccion_evento'] ?? null);
        $coordinates = self::coordinates($own['ubicacion_latitud'] ?? null, $own['ubicacion_longitud'] ?? null)
            ?? self::coordinates($venue['latitud'] ?? null, $venue['longitud'] ?? null);

        return new self(
            place: $ownPlace ?: self::text($venue['escenario'] ?? null),
            ownPlace: $ownPlace ?: null,
            venue: self::text($venue['escenario'] ?? null),
            address: self::text($own['ubicacion_direccion'] ?? null) ?: self::text($venue['direccion'] ?? null),
            locality: self::text($own['ubicacion_localidad'] ?? null) ?: self::text($venue['ciudad'] ?? null),
            municipality: self::text($own['ubicacion_municipio'] ?? null),
            state: self::text($own['ubicacion_estado'] ?? null) ?: self::text($venue['estado'] ?? null),
            latitude: $coordinates[0] ?? null,
            longitude: $coordinates[1] ?? null,
        );
    }

    public function placeWithLocality(): string
    {
        if ($this->locality === '' || str_contains(mb_strtolower($this->place), mb_strtolower($this->locality))) {
            return $this->place;
        }

        return implode(', ', array_filter([$this->place, $this->locality]));
    }

    public function region(): string
    {
        return implode(', ', self::unique([$this->locality, $this->municipality, $this->state]));
    }

    public function fullAddress(): string
    {
        return implode(', ', self::unique([$this->address, $this->locality, $this->municipality, $this->state]));
    }

    /**
     * @return array{place: string, venue: string, address: string, locality: string, municipality: string, state: string, fullAddress: string, latitude: ?float, longitude: ?float}
     */
    public function toArray(): array
    {
        return [
            'place' => $this->place,
            'venue' => $this->venue,
            'address' => $this->address,
            'locality' => $this->locality,
            'municipality' => $this->municipality,
            'state' => $this->state,
            'fullAddress' => $this->fullAddress(),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }

    /**
     * @param  list<string>  $parts
     * @return list<string>
     */
    private static function unique(array $parts): array
    {
        $seen = [];

        foreach ($parts as $part) {
            if ($part !== '' && ! in_array(mb_strtolower($part), array_map('mb_strtolower', $seen), true)) {
                $seen[] = $part;
            }
        }

        return $seen;
    }

    private static function text(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private static function coordinates(mixed $latitude, mixed $longitude): ?array
    {
        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return null;
        }

        $latitude = (float) $latitude;
        $longitude = (float) $longitude;

        if (abs($latitude) > 90 || abs($longitude) > 180 || ($latitude == 0.0 && $longitude == 0.0)) {
            return null;
        }

        return [$latitude, $longitude];
    }
}
