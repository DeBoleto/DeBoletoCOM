<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EventSalesPointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Schema::create('puntos_ventas', function (Blueprint $table) {
            $table->increments('pk_punto_venta');
            $table->integer('pk_evento')->nullable();
            $table->string('lugar_compra')->nullable();
            $table->text('direccion')->nullable();
            $table->string('horario1')->nullable();
            $table->string('horario2')->nullable();
        });

        $values = [
            'detalle_evento:concierto' => json_encode([
                'id' => 70, 'nombre' => 'Concierto', 'descripcion' => '', 'comentarios' => '', 'imagen' => 'concierto.jpeg',
                'tiene_promocion' => false, 'ventaWeb' => true, 'lugar' => 'Parque Tabasco', 'ciudad' => 'Villahermosa', 'estado' => 'Tabasco',
                'kit' => null, 'funciones' => [['id' => 9, 'fecha' => '2027-03-10T20:00:00']], 'zonas' => [],
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);
    }

    public function test_the_event_page_lists_its_points_of_sale(): void
    {
        DB::table('puntos_ventas')->insert([
            ['pk_evento' => 70, 'lugar_compra' => ' Taquilla Parque Tabasco ', 'direccion' => 'Av. Adolfo Ruiz Cortines s/n', 'horario1' => '10:00', 'horario2' => '18:00'],
            ['pk_evento' => 70, 'lugar_compra' => 'Plaza Altabrisa', 'direccion' => null, 'horario1' => 'Lunes a sábado', 'horario2' => ''],
            ['pk_evento' => 70, 'lugar_compra' => '', 'direccion' => 'Sin nombre', 'horario1' => null, 'horario2' => null],
            ['pk_evento' => 71, 'lugar_compra' => 'Otro evento', 'direccion' => '', 'horario1' => null, 'horario2' => null],
        ]);

        $this->get('/evento/concierto')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('EventDetail')
            ->where('salesPoints', [
                ['name' => 'Taquilla Parque Tabasco', 'address' => 'Av. Adolfo Ruiz Cortines s/n', 'hours' => '10:00 - 18:00'],
                ['name' => 'Plaza Altabrisa', 'address' => '', 'hours' => 'Lunes a sábado'],
            ])
        );
    }

    public function test_without_points_of_sale_the_section_is_empty(): void
    {
        $this->get('/evento/concierto')->assertOk()->assertInertia(fn (Assert $page) => $page->where('salesPoints', []));
    }
}
