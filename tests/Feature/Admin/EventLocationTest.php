<?php

namespace Tests\Feature\Admin;

use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class EventLocationTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['boxoffice.enforce_menu_privileges' => false]);
        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();
        $this->admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
    }

    public function test_the_event_page_shows_the_venue_location_until_it_has_its_own(): void
    {
        $this->asAdmin()->get('/dashboard/eventos/10')
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Events/Show')
                ->where('location.place', 'Foro')
                ->where('location.locality', 'Villahermosa')
                ->where('location.state', 'Tabasco')
                ->where('location.own', false));
    }

    public function test_saving_the_map_location_updates_the_event_and_redis(): void
    {
        $detail = ['id' => 10, 'nombre' => 'Concierto de prueba', 'lugar' => 'Foro', 'ciudad' => 'Villahermosa'];
        $listing = [['id' => 99, 'ciudad' => 'Mérida'], ['id' => 10, 'ciudad' => 'Villahermosa', 'escenario' => 'Foro']];
        $written = [];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => match ($key) {
            'detalle_evento:concierto-de-prueba' => json_encode($detail),
            'eventos_activos_app' => json_encode($listing),
            default => null,
        });
        Redis::shouldReceive('ttl')->andReturn(3600);
        Redis::shouldReceive('setex')->andReturnUsing(function ($key, $ttl, $value) use (&$written) {
            $written[$key] = json_decode($value, true);
        });
        Redis::shouldReceive('set')->andReturnUsing(function ($key, $value) use (&$written) {
            $written[$key] = json_decode($value, true);
        });

        $this->asAdmin()->from('/dashboard/eventos/10')->put('/dashboard/eventos/10/ubicacion', [
            'place' => 'Parque  Tomás Garrido',
            'address' => 'Av. Ruiz Cortines s/n',
            'locality' => 'Tamulté de las Sabanas',
            'municipality' => 'Centro',
            'state' => 'Tabasco',
            'latitude' => '17.9951234',
            'longitude' => '-92.94',
        ])->assertRedirect('/dashboard/eventos/10')->assertSessionHas('success');

        $row = DB::table('eventos')->where('pk_evento', 10)->first();
        $this->assertSame('Parque Tomás Garrido', $row->ubicacion_lugar);
        $this->assertSame('Parque Tomás Garrido', $row->direccion);
        $this->assertSame('Centro', $row->ubicacion_municipio);
        $this->assertEqualsWithDelta(17.995123, (float) $row->ubicacion_latitud, 0.0000001);

        $event = EventoVista::query()->findOrFail(10);
        $this->assertSame('Parque Tomás Garrido', $event->direccionVisible());
        $this->assertSame('Av. Ruiz Cortines s/n, Tamulté de las Sabanas, Centro, Tabasco', $event->ubicacion()->fullAddress());

        $this->assertSame('Parque Tomás Garrido', $written['detalle_evento:concierto-de-prueba']['lugar']);
        $this->assertSame('Centro', $written['detalle_evento:concierto-de-prueba']['municipio']);
        $this->assertSame('Tamulté de las Sabanas', $written['detalle_evento:concierto-de-prueba']['ciudad']);
        $this->assertSame('Concierto de prueba', $written['detalle_evento:concierto-de-prueba']['nombre']);
        $this->assertSame(['Mérida', 'Villahermosa'], array_column($written['eventos_activos_app'], 'ciudad'));
        $this->assertSame('Parque Tomás Garrido', $written['eventos_activos_app'][1]['escenario']);
        $this->assertArrayNotHasKey('latitud', $written['eventos_activos_app'][1]);
    }

    public function test_place_and_state_are_required_and_empty_resets_to_the_venue(): void
    {
        $this->asAdmin()->put('/dashboard/eventos/10/ubicacion', ['address' => 'Calle 1'])
            ->assertSessionHasErrors(['place', 'state']);

        DB::table('eventos')->where('pk_evento', 10)->update(['ubicacion_lugar' => 'Parque', 'ubicacion_estado' => 'Tabasco', 'direccion' => 'Parque']);

        $this->asAdmin()->put('/dashboard/eventos/10/ubicacion', ['place' => '', 'state' => ''])->assertSessionHas('success');

        $row = DB::table('eventos')->where('pk_evento', 10)->first();
        $this->assertNull($row->ubicacion_lugar);
        $this->assertNull($row->direccion);
        $this->assertSame('Foro', EventoVista::query()->findOrFail(10)->direccionVisible());
    }

    public function test_search_and_reverse_go_through_the_geocoder(): void
    {
        Http::fake([
            'photon.komoot.io/*' => Http::response(['features' => [[
                'geometry' => ['coordinates' => [-92.93, 17.98]],
                'properties' => ['osm_key' => 'amenity', 'name' => 'Teatro Esperanza Iris', 'city' => 'Villahermosa', 'state' => 'Tabasco'],
            ]]]),
            'nominatim.openstreetmap.org/*' => Http::response([
                'lat' => '17.98', 'lon' => '-92.93', 'category' => 'amenity', 'name' => 'Teatro Esperanza Iris',
                'address' => ['road' => 'Paseo Tabasco', 'city' => 'Villahermosa', 'county' => 'Centro', 'state' => 'Tabasco'],
            ]),
        ]);

        $this->asAdmin()->getJson('/dashboard/eventos/ubicacion/buscar?q=teatro&lat=18&lng=-93')
            ->assertOk()
            ->assertJsonPath('resultados.0.lugar', 'Teatro Esperanza Iris');

        $this->asAdmin()->getJson('/dashboard/eventos/ubicacion/reverso?lat=17.98&lng=-92.93')
            ->assertOk()
            ->assertJsonPath('ubicacion.municipio', 'Centro');

        $this->asAdmin()->getJson('/dashboard/eventos/ubicacion/reverso?lat=200&lng=-92.93')->assertUnprocessable();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'bbox=') && $request->hasHeader('User-Agent'));
    }

    public function test_guests_cannot_use_the_geocoder(): void
    {
        $this->getJson('/dashboard/eventos/ubicacion/buscar?q=teatro')->assertUnauthorized();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin, 'admin')->withSession(['backoffice.menu.admin' => []]);
    }
}
