<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RaceRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Schema::create('eventos_rutas', function (Blueprint $table) {
            $table->increments('pk_evento_ruta');
            $table->integer('pk_evento');
            $table->integer('pk_evento_localidad')->nullable();
            $table->string('nombre');
            $table->integer('vueltas')->default(1);
            $table->string('color')->default('#f5b82e');
            $table->integer('distancia_m')->default(0);
            $table->longText('trazo');
            $table->longText('puntos');
            $table->integer('orden')->default(0);
            $table->integer('eliminado')->default(0);
        });

        $values = [
            'detalle_evento:carrera-guadalupana' => json_encode([
                'id' => 70, 'nombre' => 'Carrera Guadalupana', 'descripcion' => '', 'comentarios' => '', 'imagen' => 'carrera.jpeg',
                'tiene_promocion' => false, 'ventaWeb' => true, 'lugar' => 'Hangar Petrolera', 'ciudad' => 'Villahermosa', 'estado' => 'Tabasco',
                'kit' => null, 'funciones' => [['id' => 9, 'fecha' => '2027-03-10T07:00:00']], 'zonas' => [],
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);
    }

    public function test_the_race_page_gets_each_distance_with_its_route_and_markers(): void
    {
        $path = [[-92.93, 17.99], [-92.94, 17.995], [-92.945, 18.001]];
        $this->route(['nombre' => '10K', 'vueltas' => 2, 'orden' => 2, 'distancia_m' => 5000]);
        $this->route(['nombre' => '5K', 'orden' => 1, 'pk_evento_localidad' => 31, 'distancia_m' => 2100, 'trazo' => json_encode($path), 'puntos' => json_encode([
            ['tipo' => 'salida_meta', 'nombre' => 'Hangar Petrolera', 'lng' => -92.93, 'lat' => 17.99],
            ['tipo' => 'hidratacion', 'nombre' => '', 'lng' => -92.94, 'lat' => 17.995],
            ['tipo' => 'desconocido', 'nombre' => 'X', 'lng' => -92.94, 'lat' => 17.995],
            ['tipo' => 'interes', 'nombre' => 'Sin coordenadas'],
        ])]);
        $this->route(['nombre' => 'Borrada', 'eliminado' => 1]);
        $this->route(['nombre' => 'Sin trazo', 'trazo' => json_encode([[-92.93, 17.99]])]);
        $this->route(['nombre' => 'Otra carrera', 'pk_evento' => 71]);

        $this->get('/evento/carrera-guadalupana')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('EventDetail')
            ->has('raceRoutes', 2)
            ->where('raceRoutes.0.name', '5K')
            ->where('raceRoutes.0.zoneId', 31)
            ->where('raceRoutes.0.laps', 1)
            ->where('raceRoutes.0.distance', 2100)
            ->where('raceRoutes.0.path', $path)
            ->where('raceRoutes.0.points', [
                ['type' => 'salida_meta', 'name' => 'Hangar Petrolera', 'lng' => -92.93, 'lat' => 17.99],
                ['type' => 'hidratacion', 'name' => '', 'lng' => -92.94, 'lat' => 17.995],
            ])
            ->where('raceRoutes.1.name', '10K')
            ->where('raceRoutes.1.laps', 2)
        );
    }

    public function test_without_routes_the_page_shows_no_map(): void
    {
        $this->get('/evento/carrera-guadalupana')->assertOk()->assertInertia(fn (Assert $page) => $page->where('raceRoutes', []));
    }

    private function route(array $values): void
    {
        DB::table('eventos_rutas')->insert($values + [
            'pk_evento' => 70,
            'nombre' => '5K',
            'trazo' => json_encode([[-92.93, 17.99], [-92.94, 17.995]]),
            'puntos' => '[]',
        ]);
    }
}
