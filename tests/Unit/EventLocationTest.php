<?php

namespace Tests\Unit;

use App\Modules\Events\Support\EventGeocoder;
use App\Modules\Events\Support\EventLocation;
use PHPUnit\Framework\TestCase;

class EventLocationTest extends TestCase
{
    private const VENUE = [
        'escenario' => 'Teatro Esperanza Iris',
        'direccion_evento' => null,
        'direccion' => 'Paseo Tabasco 1401',
        'ciudad' => 'Villahermosa',
        'estado' => 'Tabasco',
        'latitud' => '17.98',
        'longitud' => '-92.93',
    ];

    public function test_without_own_location_it_uses_the_venue(): void
    {
        $location = EventLocation::resolve([], self::VENUE);

        $this->assertSame('Teatro Esperanza Iris', $location->place);
        $this->assertNull($location->ownPlace);
        $this->assertSame('Paseo Tabasco 1401, Villahermosa, Tabasco', $location->fullAddress());
        $this->assertSame([17.98, -92.93], [$location->latitude, $location->longitude]);
    }

    public function test_the_previous_event_place_still_counts(): void
    {
        $location = EventLocation::resolve([], ['direccion_evento' => 'Explanada'] + self::VENUE);

        $this->assertSame('Explanada', $location->place);
        $this->assertSame('Explanada', $location->ownPlace);
    }

    public function test_each_own_field_wins_over_the_venue(): void
    {
        $location = EventLocation::resolve([
            'ubicacion_lugar' => '  Parque   Tomás Garrido ',
            'ubicacion_direccion' => '',
            'ubicacion_localidad' => 'Villahermosa',
            'ubicacion_municipio' => 'Centro',
            'ubicacion_estado' => 'Tabasco',
            'ubicacion_latitud' => '17.995000',
            'ubicacion_longitud' => '-92.940000',
        ], self::VENUE);

        $this->assertSame('Parque Tomás Garrido', $location->place);
        $this->assertSame('Teatro Esperanza Iris', $location->venue);
        $this->assertSame('Paseo Tabasco 1401', $location->address);
        $this->assertSame('Villahermosa, Centro, Tabasco', $location->region());
        $this->assertSame([17.995, -92.94], [$location->latitude, $location->longitude]);
    }

    public function test_invalid_own_coordinates_fall_back_to_the_venue(): void
    {
        $location = EventLocation::resolve(['ubicacion_latitud' => 0, 'ubicacion_longitud' => 0], self::VENUE);

        $this->assertSame(17.98, $location->latitude);
    }

    public function test_the_region_skips_repeated_names(): void
    {
        $location = EventLocation::resolve(['ubicacion_localidad' => 'Nacajuca', 'ubicacion_municipio' => 'nacajuca'], self::VENUE);

        $this->assertSame('Nacajuca, Tabasco', $location->region());
    }

    public function test_geocoder_results_are_normalized(): void
    {
        $theatre = EventGeocoder::fromPhoton([
            'geometry' => ['coordinates' => [-92.9303, 17.9892]],
            'properties' => [
                'osm_key' => 'amenity', 'type' => 'house', 'name' => 'Teatro Esperanza Iris', 'street' => 'Paseo Tabasco',
                'housenumber' => '1401', 'postcode' => '86035', 'district' => 'Tabasco 2000', 'city' => 'Villahermosa',
                'county' => 'Centro', 'state' => 'Tabasco',
            ],
        ]);
        $street = EventGeocoder::fromNominatim([
            'lat' => '17.99', 'lon' => '-92.93', 'category' => 'highway', 'name' => 'Paseo Tabasco',
            'address' => ['road' => 'Paseo Tabasco', 'county' => 'Centro', 'state' => 'Tabasco'],
        ]);

        $this->assertSame([
            'lugar' => 'Teatro Esperanza Iris',
            'direccion' => 'Paseo Tabasco 1401, Tabasco 2000, C.P. 86035',
            'localidad' => 'Villahermosa',
            'municipio' => 'Centro',
            'estado' => 'Tabasco',
            'latitud' => 17.9892,
            'longitud' => -92.9303,
            'etiqueta' => 'Paseo Tabasco 1401, Tabasco 2000, C.P. 86035, Villahermosa, Centro, Tabasco',
        ], $theatre);
        $this->assertSame(['', 'Paseo Tabasco', 'Centro'], [$street['lugar'], $street['direccion'], $street['localidad']]);
    }
}
