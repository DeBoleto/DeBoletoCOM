<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class SyncSearchLocationTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    public function test_listing_uses_the_event_place_with_the_venue_city_state_and_coordinates(): void
    {
        $this->createLegacyCheckoutTables();
        Schema::table('view_eventos', fn (Blueprint $table) => $table->boolean('ocultar')->nullable());
        Schema::create('escenarios', function (Blueprint $table) {
            $table->integer('pk_escenario')->primary();
            $table->string('latitud')->nullable();
            $table->string('longitud')->nullable();
        });
        DB::table('escenarios')->insert(['pk_escenario' => 5, 'latitud' => '17.98', 'longitud' => '-92.93']);

        $base = ['pk_escenario' => 5, 'pk_evento_status' => 2, 'inicio_fecha' => '2026-12-30 20:00:00'];
        DB::table('eventos')->insert($base + ['pk_evento' => 10, 'evento' => 'Sin ubicación', 'friendly_url' => 'sin-ubicacion']);
        DB::table('eventos')->insert([
            $base + ['pk_evento' => 11, 'evento' => 'Con ubicación', 'friendly_url' => 'con-ubicacion', 'ubicacion_lugar' => 'Parque Tomás Garrido',
                'ubicacion_localidad' => 'Centro', 'ubicacion_estado' => 'Tabasco', 'ubicacion_latitud' => 17.995, 'ubicacion_longitud' => -92.94],
        ]);
        $view = $base + ['escenario' => 'Foro', 'ciudad' => 'Villahermosa', 'estado' => 'Tabasco', 'ocultar' => 0];
        DB::table('view_eventos')->insert([
            $view + ['pk_evento' => 10, 'evento' => 'Sin ubicación', 'friendly_url' => 'sin-ubicacion'],
            $view + ['pk_evento' => 11, 'evento' => 'Con ubicación', 'friendly_url' => 'con-ubicacion'],
        ]);

        $written = null;
        Redis::shouldReceive('set')->once()->andReturnUsing(function ($key, $value) use (&$written) {
            $written = json_decode($value, true);
        });

        $this->artisan('events:sync-search')->assertSuccessful();

        $byId = array_column($written, null, 'id');
        $this->assertSame(['Foro', 'Villahermosa', 17.98, -92.93], [$byId[10]['escenario'], $byId[10]['ciudad'], $byId[10]['latitud'], $byId[10]['longitud']]);
        $this->assertSame(['Parque Tomás Garrido', 'Villahermosa', 'Tabasco', 17.98, -92.93], [$byId[11]['escenario'], $byId[11]['ciudad'], $byId[11]['estado'], $byId[11]['latitud'], $byId[11]['longitud']]);
    }
}
