<?php

namespace Tests\Feature\Profile;

use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class ParticipantEditTest extends TestCase
{
    use LegacyCheckoutSchema;
    use RefreshDatabase;

    private Usuarios $customer;

    private int $purchaseId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->createRaceTables();

        $this->seedSeatMapEvent(['pk_evento_categoria' => 7]);
        DB::table('eventos_categorias')->insert(['pk_evento_categoria' => 7, 'carrera' => 1]);
        DB::table('eventos_kits')->insert(['pk_evento' => 10, 'entrega_fecha' => '2026-12-20 10:00:00', 'entrega_lugar' => 'Parque', 'eliminado' => 0]);
        $this->seedQuestionnaire();

        $this->customer = $this->createCustomer();
        $this->purchaseId = $this->paidPurchase($this->customer->pk_usuario);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_purchase_card_offers_editing_until_two_days_before_the_kit_delivery(): void
    {
        $this->registerWebRunner(1);

        $this->travelToMexico('2026-12-18 23:30:00');
        $this->actingAs($this->customer, 'customer')->get('/perfil/mis-compras')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('purchases.0.participants.url', route('profile.participants', 'RACE1'))
            ->where('purchases.0.participants.until', '18 de diciembre')
        );

        $this->travelToMexico('2026-12-19 00:00:00');
        $this->actingAs($this->customer, 'customer')->get('/perfil/mis-compras')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('purchases.0.participants', null)
        );
        $this->get('/perfil/compras/RACE1/participantes')
            ->assertRedirect(route('profile.purchases'))
            ->assertSessionHas('error', 'Los datos de los participantes ya no se pueden modificar.');
    }

    public function test_without_kit_delivery_date_or_questionnaire_there_is_no_button(): void
    {
        $this->registerWebRunner(1);
        $this->travelToMexico('2026-12-10 12:00:00');

        DB::table('eventos_kits')->update(['entrega_fecha' => null]);
        $this->actingAs($this->customer, 'customer')->get('/perfil/mis-compras')->assertInertia(fn (Assert $page) => $page->where('purchases.0.participants', null));

        DB::table('eventos_kits')->update(['entrega_fecha' => '2026-12-20 10:00:00']);
        DB::table('eventos_cuestionarios_preguntas')->update(['eliminado' => 1]);
        $this->actingAs($this->customer, 'customer')->get('/perfil/mis-compras')->assertInertia(fn (Assert $page) => $page->where('purchases.0.participants', null));
    }

    public function test_the_form_shows_the_current_answers_and_the_legacy_columns(): void
    {
        $this->registerWebRunner(1);
        DB::table('evento_boleto_carrera')->insert([
            'pk_evento_compra' => $this->purchaseId, 'pk_evento_funcion_boleto' => 2, 'nombre' => 'Marta Ruiz',
            'telefono' => '9937778899', 'talla' => 2, 'nombre_emergencia' => 'Juan Ruiz', 'num_participante' => 15,
        ]);
        $this->travelToMexico('2026-12-10 12:00:00');

        $this->actingAs($this->customer, 'customer')->get('/perfil/compras/RACE1/participantes')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Profile/Participants')
            ->where('until', '18 de diciembre')
            ->has('questions', 4)
            ->where('participants.0.locality', 'Preferente')
            ->where('participants.0.answers', [1 => 'Luis Pérez', 2 => '12', 3 => '9931112233', 4 => 'Rosa Pérez'])
            ->where('participants.1.number', 15)
            ->where('participants.1.answers', [1 => 'Marta Ruiz', 2 => '11', 3 => '9937778899', 4 => 'Juan Ruiz'])
        );
    }

    public function test_saving_replaces_the_answers_and_the_fixed_columns(): void
    {
        $runner = $this->registerWebRunner(1);
        DB::table('evento_boleto_carrera_respuestas')->insert([
            'pk_evento_boleto_carrera' => $runner, 'pk_evento_cuestionario_pregunta' => 99, 'respuesta' => 'Pregunta quitada',
        ]);
        $this->travelToMexico('2026-12-10 12:00:00');

        $this->actingAs($this->customer, 'customer')->put('/perfil/compras/RACE1/participantes', ['participantes' => [
            $runner => ['respuestas' => [1 => 'Luis Pérez Gómez', 2 => '11', 3 => '9930000000', 4 => '']],
        ]])->assertRedirect(route('profile.participants', 'RACE1'))->assertSessionHas('success');

        $row = DB::table('evento_boleto_carrera')->where('pk_evento_boleto_carrera', $runner)->first();
        $this->assertSame('Luis Pérez Gómez', $row->nombre);
        $this->assertSame('9930000000', $row->telefono);
        $this->assertSame('', $row->nombre_emergencia);
        $this->assertSame(
            [1 => 'Luis Pérez Gómez', 2 => 'Mediana', 3 => '9930000000', 99 => 'Pregunta quitada'],
            DB::table('evento_boleto_carrera_respuestas')->where('pk_evento_boleto_carrera', $runner)->orderBy('pk_evento_cuestionario_pregunta')->pluck('respuesta', 'pk_evento_cuestionario_pregunta')->all(),
        );
        $this->assertSame(11, (int) DB::table('evento_boleto_carrera_respuestas')->where('pk_evento_cuestionario_pregunta', 2)->value('pk_cuestionario_pregunta_opcion'));
    }

    public function test_required_answers_are_validated(): void
    {
        $runner = $this->registerWebRunner(1);
        $this->travelToMexico('2026-12-10 12:00:00');

        $this->actingAs($this->customer, 'customer')->put('/perfil/compras/RACE1/participantes', ['participantes' => [
            $runner => ['respuestas' => [1 => '', 2 => '99', 3 => '9930000000']],
        ]])->assertSessionHasErrors(["participantes.{$runner}.respuestas.1", "participantes.{$runner}.respuestas.2"]);

        $this->assertSame('Luis Pérez', DB::table('evento_boleto_carrera')->where('pk_evento_boleto_carrera', $runner)->value('nombre'));
    }

    public function test_other_customers_cannot_edit_the_purchase(): void
    {
        $this->registerWebRunner(1);
        $this->travelToMexico('2026-12-10 12:00:00');
        $other = $this->createCustomer(['telefono' => '9939999999', 'correo' => 'otro@gmail.com']);

        $this->actingAs($other, 'customer')->get('/perfil/compras/RACE1/participantes')->assertNotFound();
        $this->actingAs($other, 'customer')->put('/perfil/compras/RACE1/participantes', ['participantes' => []])->assertNotFound();
    }

    private function travelToMexico(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, 'America/Mexico_City'));
    }

    private function paidPurchase(int $customerId): int
    {
        $purchaseId = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => $customerId, 'pk_evento' => 10, 'pk_evento_funcion' => 20,
            'pk_evento_compra_tipo' => 3, 'codigo' => 'RACE1', 'estatus' => 0, 'total_compra' => 500,
        ]);

        foreach ([1, 2] as $ticket) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento_funcion_boleto' => $ticket, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30,
                'pk_evento_funcion_boleto_status' => 2, 'pk_evento_compra' => $purchaseId, 'asiento' => 'GENERAL',
            ]);
        }

        return $purchaseId;
    }

    private function registerWebRunner(int $ticket): int
    {
        $runner = DB::table('evento_boleto_carrera')->insertGetId([
            'pk_evento_compra' => $this->purchaseId, 'pk_evento_funcion_boleto' => $ticket, 'nombre' => 'Luis Pérez',
            'telefono' => '9931112233', 'nombre_emergencia' => 'Rosa Pérez', 'num_participante' => 0,
        ]);

        DB::table('evento_boleto_carrera_respuestas')->insert([
            ['pk_evento_boleto_carrera' => $runner, 'pk_evento_cuestionario_pregunta' => 1, 'pk_cuestionario_pregunta_opcion' => null, 'respuesta' => 'Luis Pérez'],
            ['pk_evento_boleto_carrera' => $runner, 'pk_evento_cuestionario_pregunta' => 2, 'pk_cuestionario_pregunta_opcion' => 12, 'respuesta' => 'Grande'],
            ['pk_evento_boleto_carrera' => $runner, 'pk_evento_cuestionario_pregunta' => 3, 'pk_cuestionario_pregunta_opcion' => null, 'respuesta' => '9931112233'],
            ['pk_evento_boleto_carrera' => $runner, 'pk_evento_cuestionario_pregunta' => 4, 'pk_cuestionario_pregunta_opcion' => null, 'respuesta' => 'Rosa Pérez'],
        ]);

        return $runner;
    }

    private function seedQuestionnaire(): void
    {
        $questions = [
            1 => ['Nombre completo', 'texto', 1],
            2 => ['Talla de playera', 'seleccion', 1],
            3 => ['Teléfono', 'texto', 1],
            4 => ['Nombre del contacto de emergencia', 'texto', 0],
        ];

        foreach ($questions as $id => [$label, $type, $required]) {
            DB::table('cuestionarios_preguntas')->insert(['pk_cuestionario_pregunta' => $id, 'pregunta' => $label, 'tipo' => $type, 'eliminado' => 0]);
            DB::table('eventos_cuestionarios_preguntas')->insert([
                'pk_evento_cuestionario_pregunta' => $id, 'pk_evento' => 10, 'pk_cuestionario_pregunta' => $id,
                'obligatoria' => $required, 'orden' => $id, 'eliminado' => 0,
            ]);
        }

        DB::table('cuestionarios_preguntas_opciones')->insert([
            ['pk_cuestionario_pregunta_opcion' => 11, 'pk_cuestionario_pregunta' => 2, 'opcion' => 'Mediana', 'orden' => 1, 'eliminado' => 0],
            ['pk_cuestionario_pregunta_opcion' => 12, 'pk_cuestionario_pregunta' => 2, 'opcion' => 'Grande', 'orden' => 2, 'eliminado' => 0],
        ]);
    }

    private function createRaceTables(): void
    {
        if (! Schema::hasTable('eventos_categorias')) {
            Schema::create('eventos_categorias', function (Blueprint $table) {
                $table->integer('pk_evento_categoria')->primary();
                $table->integer('carrera')->default(0);
            });
        }

        Schema::create('eventos_kits', function (Blueprint $table) {
            $table->increments('pk_evento_kit');
            $table->integer('pk_evento');
            $table->dateTime('entrega_fecha')->nullable();
            $table->string('entrega_lugar')->default('');
            $table->boolean('eliminado')->default(0);
        });

        Schema::create('cuestionarios_preguntas', function (Blueprint $table) {
            $table->integer('pk_cuestionario_pregunta')->primary();
            $table->string('pregunta');
            $table->string('tipo');
            $table->boolean('eliminado')->default(0);
        });

        Schema::create('cuestionarios_preguntas_opciones', function (Blueprint $table) {
            $table->integer('pk_cuestionario_pregunta_opcion')->primary();
            $table->integer('pk_cuestionario_pregunta');
            $table->string('opcion');
            $table->integer('orden')->default(0);
            $table->boolean('eliminado')->default(0);
        });

        Schema::create('eventos_cuestionarios_preguntas', function (Blueprint $table) {
            $table->integer('pk_evento_cuestionario_pregunta')->primary();
            $table->integer('pk_evento');
            $table->integer('pk_cuestionario_pregunta');
            $table->boolean('obligatoria')->default(0);
            $table->integer('orden')->default(0);
            $table->boolean('eliminado')->default(0);
        });

        Schema::create('evento_boleto_carrera', function (Blueprint $table) {
            $table->increments('pk_evento_boleto_carrera');
            $table->integer('pk_evento_compra')->nullable();
            $table->integer('pk_evento_funcion_boleto')->nullable();
            $table->string('nombre')->nullable();
            $table->string('correo')->nullable();
            $table->string('telefono')->nullable();
            $table->date('fecha_nacimiento')->nullable();
            $table->integer('talla')->nullable()->default(1);
            $table->integer('tipo_sangre')->nullable();
            $table->integer('genero')->nullable();
            $table->string('nombre_emergencia')->nullable();
            $table->string('telefono_emergencia')->nullable();
            $table->integer('num_participante')->nullable()->default(0);
            $table->dateTime('creacion_fecha')->nullable();
            $table->dateTime('modificacion_fecha')->nullable();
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
