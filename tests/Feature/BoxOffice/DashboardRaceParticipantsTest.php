<?php

namespace Tests\Feature\BoxOffice;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class DashboardRaceParticipantsTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->createLegacyCheckoutTables();

        if (! Schema::hasColumn('eventos', 'direccion')) {
            Schema::table('eventos', fn (Blueprint $table) => $table->string('direccion')->nullable());
        }
        Schema::table('eventos', fn (Blueprint $table) => $table->date('fin_fecha')->nullable());
        Schema::create('escenarios', function (Blueprint $table) {
            $table->integer('pk_escenario')->primary();
            $table->string('escenario');
            $table->integer('pk_ciudad');
        });
        Schema::create('ciudades', function (Blueprint $table) {
            $table->integer('pk_ciudad')->primary();
            $table->string('ciudad');
            $table->integer('pk_estado');
        });
        Schema::create('estados', function (Blueprint $table) {
            $table->integer('pk_estado')->primary();
            $table->string('estado');
        });
        Schema::create('usuarios_eventos', function (Blueprint $table) {
            $table->integer('pk_usuario');
            $table->integer('pk_evento');
            $table->boolean('eliminado')->default(0);
        });
        Schema::create('privilegios', fn (Blueprint $table) => $table->integer('pk_privilegio')->primary());
        Schema::create('usuarios_privilegios', function (Blueprint $table) {
            $table->integer('pk_usuario');
            $table->integer('pk_privilegio');
        });
        Schema::create('eventos_categorias', function (Blueprint $table) {
            $table->integer('pk_evento_categoria')->primary();
            $table->boolean('carrera')->default(0);
        });

        DB::table('escenarios')->insert(['pk_escenario' => 1, 'escenario' => 'Parque', 'pk_ciudad' => 1]);
        DB::table('ciudades')->insert(['pk_ciudad' => 1, 'ciudad' => 'Villahermosa', 'pk_estado' => 1]);
        DB::table('estados')->insert(['pk_estado' => 1, 'estado' => 'Tabasco']);
        DB::table('eventos_categorias')->insert([['pk_evento_categoria' => 7, 'carrera' => 1], ['pk_evento_categoria' => 3, 'carrera' => 0]]);

        foreach ([[11, 'Carrera 10K', 7], [12, 'Concierto', 3]] as [$id, $name, $category]) {
            DB::table('eventos')->insert([
                'pk_evento' => $id, 'evento' => $name, 'pk_escenario' => 1, 'pk_evento_categoria' => $category,
                'pk_evento_tipo' => 1, 'pk_evento_status' => 2, 'inicio_fecha' => '2099-01-0'.($id - 10).' 08:00:00',
            ]);
        }
    }

    public function test_race_events_show_the_participants_report_button(): void
    {
        config(['boxoffice.enforce_menu_privileges' => false]);
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        DB::table('usuarios_eventos')->insert([['pk_usuario' => $admin->pk_usuario, 'pk_evento' => 11], ['pk_usuario' => $admin->pk_usuario, 'pk_evento' => 12]]);

        $this->actingAs($admin, 'boxoffice')->withSession(['backoffice.menu.boxoffice' => []])
            ->get('/boxoffice/inicio')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BoxOffice/Dashboard')
                ->where('canExportParticipants', true)
                ->where('events.0.name', 'Concierto')
                ->where('events.0.race', false)
                ->where('events.1.name', 'Carrera 10K')
                ->where('events.1.race', true));
    }

    public function test_the_button_needs_access_to_the_reports_section(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        DB::table('usuarios_eventos')->insert([['pk_usuario' => $admin->pk_usuario, 'pk_evento' => 11], ['pk_usuario' => $admin->pk_usuario, 'pk_evento' => 12]]);
        $inicio = [['label' => 'Inicio', 'icon' => null, 'items' => [['label' => 'Inicio', 'url' => '/boxoffice/inicio', 'section' => 'inicio']]]];
        $reportes = [['label' => 'Reportes', 'icon' => null, 'items' => [['label' => 'Reportes', 'url' => '/boxoffice/reportes', 'section' => 'reportes']]]];

        $this->actingAs($admin, 'boxoffice')->withSession(['backoffice.menu.boxoffice' => $inicio])
            ->get('/boxoffice/inicio')
            ->assertInertia(fn (Assert $page) => $page->where('canExportParticipants', false));

        $this->actingAs($admin, 'boxoffice')->withSession(['backoffice.menu.boxoffice' => $reportes])
            ->get('/boxoffice/inicio')
            ->assertInertia(fn (Assert $page) => $page->where('canExportParticipants', true));
    }
}
