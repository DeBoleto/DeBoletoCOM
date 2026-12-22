<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Services\Checkout\CheckoutStore;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class RaceSaleTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $seller;

    protected function setUp(): void
    {
        parent::setUp();

        config(['boxoffice.enforce_menu_privileges' => false]);

        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->createRaceTables();
        $this->createCashRegisterTables();

        $this->seedSeatMapEvent(['pk_evento_categoria' => 7], ['capacidad' => 100]);
        DB::table('eventos_categorias')->insert(['pk_evento_categoria' => 7, 'carrera' => 1]);
        DB::table('eventos_localidades')->insert([
            'pk_evento_localidad' => 31, 'pk_evento' => 10, 'evento_localidad' => '5K',
            'precio' => 300, 'comision' => 10, 'comisionWeb' => 20, 'capacidad' => 100,
        ]);
        $this->seedQuestionnaire();

        $this->seller = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'taquilla@deboleto.mx', 'telefono' => '9930000000']);
        DB::table('cajas_aperturas')->insert([
            'pk_usuario' => $this->seller->pk_usuario, 'estatus' => 1, 'apertura_fecha' => now(), 'monto_apertura' => 0,
        ]);
    }

    public function test_the_sale_page_shows_the_race_questionnaire(): void
    {
        $this->actingAs($this->seller, 'boxoffice')
            ->get('/boxoffice/tickets/checkout/10/seleccion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BoxOffice/Tickets/Checkout/Selection')
                ->where('event.mode', 'quantities')
                ->has('race.questions', 3)
                ->where('race.questions.0.field', 'nombre')
                ->where('race.questions.1.options.1.label', 'G')
            );
    }

    public function test_each_participant_becomes_a_ticket_and_is_registered_on_payment(): void
    {
        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/seleccion', $this->selection())
            ->assertSessionHasNoErrors();

        $state = app(CheckoutStore::class)->get(10);
        $this->assertCount(2, $state->lines);
        $this->assertCount(2, $state->participants);

        $this->actingAs($this->seller, 'boxoffice')
            ->get('/boxoffice/tickets/checkout/10/seleccion')
            ->assertInertia(fn (Assert $page) => $page
                ->where('payment.lines', fn ($lines) => collect($lines)->pluck('label')->sort()->values()->all() === ['Ana Ruiz', 'Luis Pérez'])
            );

        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/confirmar', [
                'acepto' => true, 'token' => (string) Str::uuid(), 'telefono' => '9931112233',
            ])
            ->assertSessionMissing('error')
            ->assertRedirect('/boxoffice/tickets/checkout/10/venta-registrada');

        $runners = DB::table('evento_boleto_carrera')->orderBy('nombre')->get();
        $this->assertSame(['Ana Ruiz', 'Luis Pérez'], $runners->pluck('nombre')->all());
        $this->assertSame('ana@gmail.com', $runners[0]->correo);

        $ticketOf = fn ($runner) => (int) DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', $runner->pk_evento_funcion_boleto)->value('pk_evento_localidad');
        $this->assertSame(31, $ticketOf($runners[0]));
        $this->assertSame(30, $ticketOf($runners[1]));

        $this->assertSame(
            ['G', 'M'],
            DB::table('evento_boleto_carrera_respuestas')->where('pk_evento_cuestionario_pregunta', 2)->orderBy('respuesta')->pluck('respuesta')->all(),
        );
    }

    public function test_without_ranges_runners_are_numbered_from_one(): void
    {
        DB::table('eventos_compras')->insert(['pk_evento_compra' => 900, 'pk_evento' => 10]);
        DB::table('evento_boleto_carrera')->insert(
            ['pk_evento_compra' => 900, 'pk_evento_funcion_boleto' => 9000, 'nombre' => 'Antes', 'num_participante' => 2],
        );

        $this->sell();

        $this->assertSame(
            [1, 3],
            DB::table('evento_boleto_carrera')->where('pk_evento_compra', '!=', 900)->orderBy('pk_evento_boleto_carrera')
                ->pluck('num_participante')->map(fn ($n) => (int) $n)->all(),
        );
    }

    public function test_runners_take_the_next_free_numbers_filling_the_ranges_in_order(): void
    {
        DB::table('eventos_carrera_numeracion')->insert([
            ['pk_evento' => 10, 'numero_inicial' => 500, 'numero_final' => null, 'eliminado' => 0],
            ['pk_evento' => 10, 'numero_inicial' => 1, 'numero_final' => 2, 'eliminado' => 0],
            ['pk_evento' => 10, 'numero_inicial' => 3, 'numero_final' => 99, 'eliminado' => 1],
        ]);
        // El 1 ya lo tiene un corredor de otra compra del evento; el 2 de otro evento no cuenta.
        DB::table('eventos_compras')->insert([
            ['pk_evento_compra' => 900, 'pk_evento' => 10],
            ['pk_evento_compra' => 901, 'pk_evento' => 11],
        ]);
        DB::table('evento_boleto_carrera')->insert([
            ['pk_evento_compra' => 900, 'pk_evento_funcion_boleto' => 9000, 'nombre' => 'Antes', 'num_participante' => 1],
            ['pk_evento_compra' => 901, 'pk_evento_funcion_boleto' => 9001, 'nombre' => 'Otro evento', 'num_participante' => 2],
        ]);

        $this->sell();

        $this->assertSame(
            ['Luis Pérez' => 2, 'Ana Ruiz' => 500],
            DB::table('evento_boleto_carrera')->whereNotIn('pk_evento_compra', [900, 901])->orderBy('pk_evento_boleto_carrera')
                ->pluck('num_participante', 'nombre')->map(fn ($n) => (int) $n)->all(),
        );
    }

    private function sell(): void
    {
        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/seleccion', $this->selection())
            ->assertSessionHasNoErrors();

        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/confirmar', [
                'acepto' => true, 'token' => (string) Str::uuid(), 'telefono' => '9931112233',
            ])
            ->assertSessionMissing('error');
    }

    public function test_required_answers_and_category_are_validated(): void
    {
        $selection = $this->selection();
        $selection['participantes'][0]['respuestas'][1] = '';
        $selection['participantes'][1]['localidad'] = null;

        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/seleccion', $selection)
            ->assertSessionHasErrors(['participantes.0.respuestas.1', 'participantes.1.localidad']);

        $this->assertNull(app(CheckoutStore::class)->get(10));
    }

    private function selection(): array
    {
        return ['funcion' => 20, 'tipo_pago' => 1, 'participantes' => [
            ['localidad' => 30, 'respuestas' => [1 => 'Luis Pérez', 2 => '11', 3 => '']],
            ['localidad' => 31, 'respuestas' => [1 => 'Ana Ruiz', 2 => '12', 3 => 'ana@gmail.com']],
        ]];
    }

    private function seedQuestionnaire(): void
    {
        $questions = [
            [1, 'Nombre completo', 'texto', 1],
            [2, 'Talla de playera', 'seleccion', 1],
            [3, 'Correo electrónico', 'texto', 0],
        ];

        foreach ($questions as $order => [$id, $label, $type, $required]) {
            DB::table('cuestionarios_preguntas')->insert(['pk_cuestionario_pregunta' => $id, 'pregunta' => $label, 'tipo' => $type, 'eliminado' => 0]);
            DB::table('eventos_cuestionarios_preguntas')->insert([
                'pk_evento_cuestionario_pregunta' => $id, 'pk_evento' => 10, 'pk_cuestionario_pregunta' => $id,
                'obligatoria' => $required, 'orden' => $order, 'eliminado' => 0,
            ]);
        }

        DB::table('cuestionarios_preguntas_opciones')->insert([
            ['pk_cuestionario_pregunta_opcion' => 11, 'pk_cuestionario_pregunta' => 2, 'opcion' => 'M', 'orden' => 1, 'eliminado' => 0],
            ['pk_cuestionario_pregunta_opcion' => 12, 'pk_cuestionario_pregunta' => 2, 'opcion' => 'G', 'orden' => 2, 'eliminado' => 0],
        ]);
    }

    private function createRaceTables(): void
    {
        Schema::create('eventos_categorias', function (Blueprint $table) {
            $table->integer('pk_evento_categoria')->primary();
            $table->integer('carrera')->default(0);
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
            $table->string('nombre_emergencia')->nullable();
            $table->string('telefono_emergencia')->nullable();
            $table->integer('num_participante')->nullable();
            $table->dateTime('creacion_fecha')->nullable();
            $table->dateTime('modificacion_fecha')->nullable();
        });

        Schema::create('eventos_carrera_numeracion', function (Blueprint $table) {
            $table->increments('pk_evento_carrera_numeracion');
            $table->integer('pk_evento');
            $table->integer('numero_inicial');
            $table->integer('numero_final')->nullable();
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

    private function createCashRegisterTables(): void
    {
        Schema::create('cajas_aperturas', function (Blueprint $table) {
            $table->increments('pk_caja_apertura');
            $table->integer('pk_usuario');
            $table->string('caja')->nullable();
            $table->integer('estatus');
            $table->dateTime('apertura_fecha');
            $table->decimal('monto_apertura', 10, 2)->default(0);
            $table->boolean('eliminado')->default(0);
        });

        Schema::create('cajas_aperturas_compras', function (Blueprint $table) {
            $table->increments('pk_caja_apertura_compra');
            $table->integer('pk_caja_apertura');
            $table->integer('pk_evento_compra');
            $table->integer('creacion_pk_usuario')->nullable();
            $table->dateTime('creacion_fecha')->nullable();
        });

        Schema::create('privilegios', function (Blueprint $table) {
            $table->integer('pk_privilegio')->primary();
            $table->integer('pk_privilegio_categoria')->nullable();
            $table->integer('menu')->default(0);
            $table->integer('activo')->default(1);
            $table->integer('menu_orden')->default(0);
        });

        Schema::create('privilegios_categorias', function (Blueprint $table) {
            $table->integer('pk_privilegio_categoria')->primary();
            $table->integer('menu_orden')->default(0);
        });

        Schema::create('usuarios_privilegios', function (Blueprint $table) {
            $table->integer('pk_usuario');
            $table->integer('pk_privilegio');
        });
    }
}
