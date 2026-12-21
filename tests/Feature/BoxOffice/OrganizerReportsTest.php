<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Exports\RaceParticipantsExport;
use App\Modules\BoxOffice\Http\Controllers\OrganizerReportsController;
use App\Modules\BoxOffice\Queries\EventReportQuery;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class OrganizerReportsTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.organizer.reports_secret' => 'secreto-de-prueba']);
        $this->createLegacyCheckoutTables();
        $this->createRaceTables();
        $this->seedSeatMapEvent();
    }

    public function test_the_general_report_downloads_with_a_valid_link(): void
    {
        $response = $this->get($this->link('general', 10));

        $response->assertOk();
        $this->assertStringStartsWith('application/pdf', (string) $response->headers->get('Content-Type'));
    }

    public function test_race_participants_download_as_excel_only_for_races(): void
    {
        $this->get($this->link('participantes', 10))->assertNotFound();

        DB::table('eventos_categorias')->insert(['pk_evento_categoria' => 7, 'carrera' => 1]);
        DB::table('view_eventos')->where('pk_evento', 10)->update(['pk_evento_categoria' => 7]);

        $response = $this->get($this->link('participantes', 10));

        $response->assertOk();
        $this->assertStringContainsString('participantes-10.xlsx', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_participants_use_the_registration_questionnaire_answers(): void
    {
        DB::table('cuestionarios_preguntas')->insert([
            ['pk_cuestionario_pregunta' => 1, 'pregunta' => 'Nombre completo', 'tipo' => 'texto', 'eliminado' => 0],
            ['pk_cuestionario_pregunta' => 2, 'pregunta' => 'Talla de playera', 'tipo' => 'seleccion', 'eliminado' => 0],
            ['pk_cuestionario_pregunta' => 3, 'pregunta' => 'Fecha de nacimiento', 'tipo' => 'fecha', 'eliminado' => 0],
            ['pk_cuestionario_pregunta' => 4, 'pregunta' => 'Club', 'tipo' => 'texto', 'eliminado' => 0],
        ]);
        DB::table('eventos_cuestionarios_preguntas')->insert([
            ['pk_evento_cuestionario_pregunta' => 11, 'pk_evento' => 10, 'pk_cuestionario_pregunta' => 1, 'orden' => 1, 'eliminado' => 0],
            ['pk_evento_cuestionario_pregunta' => 12, 'pk_evento' => 10, 'pk_cuestionario_pregunta' => 2, 'orden' => 2, 'eliminado' => 0],
            ['pk_evento_cuestionario_pregunta' => 13, 'pk_evento' => 10, 'pk_cuestionario_pregunta' => 3, 'orden' => 3, 'eliminado' => 0],
            ['pk_evento_cuestionario_pregunta' => 14, 'pk_evento' => 10, 'pk_cuestionario_pregunta' => 4, 'orden' => 4, 'eliminado' => 1],
            ['pk_evento_cuestionario_pregunta' => 15, 'pk_evento' => 99, 'pk_cuestionario_pregunta' => 4, 'orden' => 1, 'eliminado' => 0],
        ]);
        $purchase = DB::table('eventos_compras')->insertGetId(['pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 1, 'estatus' => 0]);
        $ticket = fn () => DB::table('eventos_funciones_boletos')->insertGetId([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $purchase,
            'pk_evento_funcion_boleto_status' => 2, 'precio' => 500, 'asiento' => 'NA',
        ]);
        [$online, $legacy, $pending] = [$ticket(), $ticket(), $ticket()];
        $runner = DB::table('evento_boleto_carrera')->insertGetId([
            'pk_evento_compra' => $purchase, 'pk_evento_funcion_boleto' => $online, 'num_participante' => 7,
            'nombre' => 'Ana López', 'creacion_fecha' => '2026-12-20 10:00:00',
        ]);
        DB::table('evento_boleto_carrera_respuestas')->insert([
            ['pk_evento_boleto_carrera' => $runner, 'pk_evento_cuestionario_pregunta' => 11, 'respuesta' => 'Ana López'],
            ['pk_evento_boleto_carrera' => $runner, 'pk_evento_cuestionario_pregunta' => 12, 'respuesta' => 'M'],
            ['pk_evento_boleto_carrera' => $runner, 'pk_evento_cuestionario_pregunta' => 13, 'respuesta' => '1990-05-04'],
            ['pk_evento_boleto_carrera' => $runner, 'pk_evento_cuestionario_pregunta' => 14, 'respuesta' => 'Corredores Tabasco'],
        ]);
        DB::table('evento_boleto_carrera')->insert([
            'pk_evento_compra' => $purchase, 'pk_evento_funcion_boleto' => $legacy, 'num_participante' => 8,
            'nombre' => 'Luis Pérez', 'fecha_nacimiento' => '2000-01-01', 'talla' => 2, 'genero' => 1, 'creacion_fecha' => '2026-11-01 10:00:00',
        ]);

        $data = app(EventReportQuery::class)->raceParticipants(10, null, null);
        $export = new RaceParticipantsExport(10, $data['registered'], $data['pending'], $data['questions'], $data['answers']);
        $rows = collect($export->array())->keyBy('Folio');

        // La talla anterior va en "Talla de playera"; el género no tiene pregunta y se agrega al final.
        $this->assertSame(
            ['Folio', 'Categoría', 'No. participante', 'Fecha de registro', 'Nombre completo', 'Talla de playera', 'Fecha de nacimiento', 'Edad', 'Club', 'Género'],
            $export->headings(),
        );
        $this->assertSame(['Ana López', 'M', '1990-05-04', 'Corredores Tabasco'], [
            $rows[$online]['Nombre completo'], $rows[$online]['Talla de playera'], $rows[$online]['Fecha de nacimiento'], $rows[$online]['Club'],
        ]);
        $this->assertSame(Carbon::parse('1990-05-04')->age, $rows[$online]['Edad']);
        // Registro anterior al cuestionario: cada pregunta sale como antes de evento_boleto_carrera
        // (la talla y el género con el catálogo), sin una segunda columna con el mismo dato.
        $this->assertSame(['Luis Pérez', 'Mediana', '2000-01-01', null, 'Masculino'], [
            $rows[$legacy]['Nombre completo'], $rows[$legacy]['Talla de playera'], $rows[$legacy]['Fecha de nacimiento'],
            $rows[$legacy]['Club'], $rows[$legacy]['Género'],
        ]);
        $this->assertNull($rows[$online]['Género']);
        $this->assertNotContains('Tipo de sangre', $export->headings());
        $this->assertSame('Preferente', $rows[$pending]['Categoría']);
        $this->assertSame('', $rows[$pending]['Nombre completo']);
    }

    public function test_without_questionnaire_answers_the_report_keeps_the_fixed_columns(): void
    {
        $purchase = DB::table('eventos_compras')->insertGetId(['pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 1, 'estatus' => 0]);
        $ticket = DB::table('eventos_funciones_boletos')->insertGetId([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $purchase,
            'pk_evento_funcion_boleto_status' => 2, 'precio' => 500, 'asiento' => 'NA',
        ]);
        DB::table('evento_boleto_carrera')->insert([
            'pk_evento_compra' => $purchase, 'pk_evento_funcion_boleto' => $ticket, 'nombre' => 'Luis Pérez', 'creacion_fecha' => '2026-11-01 10:00:00',
        ]);

        $data = app(EventReportQuery::class)->raceParticipants(10, null, null);
        $export = new RaceParticipantsExport(10, $data['registered'], $data['pending'], $data['questions'], $data['answers']);

        $this->assertSame([], $data['questions']);
        $this->assertContains('Talla', $export->headings());
        $this->assertContains('Contacto de emergencia', $export->headings());
        $this->assertSame('Luis Pérez', $export->array()[0]['Nombre']);
    }

    public function test_the_sales_summary_follows_the_general_report(): void
    {
        DB::table('eventos_localidades')->where('pk_evento_localidad', 30)->update(['capacidad' => 100]);
        $purchase = DB::table('eventos_compras')->insertGetId(['pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 3, 'estatus' => 1]);
        $ticket = fn (int $status, int $courtesy = 0, float $price = 500) => [
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $purchase,
            'pk_evento_funcion_boleto_status' => $status, 'cortesia' => $courtesy, 'precio' => $courtesy ? 0 : $price, 'asiento' => 'NA',
        ];
        DB::table('eventos_funciones_boletos')->insert([$ticket(2), $ticket(2), $ticket(2), $ticket(2, 1), $ticket(4), $ticket(8)]);
        Schema::create('gastos', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('id_evento');
            $table->decimal('monto', 12, 2);
        });
        DB::table('gastos')->insert([['id_evento' => 10, 'monto' => 300], ['id_evento' => 10, 'monto' => 100], ['id_evento' => 11, 'monto' => 999]]);

        $response = $this->getJson($this->link('resumen', 10));

        $response->assertOk()
            ->assertJsonPath('evento.id', 10)
            ->assertJsonPath('totales.funciones', 1)
            ->assertJsonPath('totales.aforo', 100)
            ->assertJsonPath('totales.vendidos', 3)
            ->assertJsonPath('totales.cortesias', 1)
            ->assertJsonPath('totales.usados', 4)
            ->assertJsonPath('totales.disponibles', 96)
            ->assertJsonPath('totales.venta', 1500)
            ->assertJsonPath('totales.porcentaje', 4)
            ->assertJsonPath('totales.pagado', 400)
            ->assertJsonPath('totales.disponible', 1100)
            ->assertJsonPath('funciones.0.fecha', '12 de diciembre de 2026')
            ->assertJsonPath('funciones.0.zonas.0.zona', 'Preferente')
            ->assertJsonPath('funciones.0.zonas.0.precio', 500)
            ->assertJsonPath('funciones.0.zonas.0.vendidos', 3);
    }

    public function test_links_without_a_valid_signature_are_refused(): void
    {
        $expires = now()->addMinutes(5)->timestamp;
        $signature = OrganizerReportsController::signature('general', 10, $expires);

        $this->get("/reportes-organizador/general/10?expires={$expires}&signature=otra")->assertForbidden();
        // Firmada para otro evento o tipo.
        $this->get("/reportes-organizador/general/11?expires={$expires}&signature={$signature}")->assertForbidden();
        $this->get("/reportes-organizador/participantes/10?expires={$expires}&signature={$signature}")->assertForbidden();
        // Vencida o con un vencimiento demasiado largo.
        $this->get($this->link('general', 10, now()->subMinute()->timestamp))->assertForbidden();
        $this->get($this->link('general', 10, now()->addHours(2)->timestamp))->assertForbidden();
        $this->get("/reportes-organizador/resumen/10?expires={$expires}&signature={$signature}")->assertForbidden();
        $this->get('/reportes-organizador/detallado/10?expires='.$expires.'&signature='.$signature)->assertNotFound();

        config(['services.organizer.reports_secret' => '']);
        $this->get($this->link('general', 10))->assertForbidden();
    }

    private function link(string $tipo, int $evento, ?int $expires = null): string
    {
        $expires ??= now()->addMinutes(5)->timestamp;

        return "/reportes-organizador/{$tipo}/{$evento}?expires={$expires}&signature="
            .OrganizerReportsController::signature($tipo, $evento, $expires);
    }

    private function createRaceTables(): void
    {
        Schema::create('eventos_categorias', function (Blueprint $table) {
            $table->integer('pk_evento_categoria')->primary();
            $table->integer('carrera')->default(0);
        });

        Schema::create('evento_boleto_carrera', function (Blueprint $table) {
            $table->increments('pk_evento_boleto_carrera');
            $table->integer('pk_evento_compra')->nullable();
            $table->integer('pk_evento_funcion_boleto')->nullable();
            $table->integer('num_participante')->nullable()->default(0);
            $table->string('nombre')->nullable();
            $table->string('correo')->nullable();
            $table->string('telefono')->nullable();
            $table->date('fecha_nacimiento')->nullable();
            foreach (['talla', 'tipo_sangre', 'tipo_extra', 'tipo_extrab', 'genero', 'discapacidad'] as $column) {
                $table->integer($column)->nullable();
            }
            $table->string('nombre_emergencia')->nullable();
            $table->string('telefono_emergencia')->nullable();
            $table->dateTime('creacion_fecha')->nullable();
            $table->dateTime('modificacion_fecha')->nullable();
        });

        Schema::create('cuestionarios_preguntas', function (Blueprint $table) {
            $table->integer('pk_cuestionario_pregunta')->primary();
            $table->string('pregunta');
            $table->string('tipo');
            $table->boolean('eliminado')->default(0);
        });

        Schema::create('eventos_cuestionarios_preguntas', function (Blueprint $table) {
            $table->integer('pk_evento_cuestionario_pregunta')->primary();
            $table->integer('pk_evento');
            $table->integer('pk_cuestionario_pregunta');
            $table->integer('orden')->default(0);
            $table->boolean('eliminado')->default(0);
        });

        Schema::create('evento_boleto_carrera_respuestas', function (Blueprint $table) {
            $table->increments('pk_evento_boleto_carrera_respuesta');
            $table->integer('pk_evento_boleto_carrera');
            $table->integer('pk_evento_cuestionario_pregunta');
            $table->integer('pk_cuestionario_pregunta_opcion')->nullable();
            $table->string('respuesta');
            $table->dateTime('creacion_fecha')->nullable();
            $table->dateTime('modificacion_fecha')->nullable();
        });
    }
}
