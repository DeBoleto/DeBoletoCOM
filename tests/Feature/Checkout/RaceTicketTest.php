<?php

namespace Tests\Feature\Checkout;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class RaceTicketTest extends TestCase
{
    use LegacyCheckoutSchema;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->createRaceTables();
    }

    public function test_race_pass_shows_the_runner_bib_and_registration(): void
    {
        $this->seedSeatMapEvent(['pk_evento_categoria' => 7]);
        DB::table('eventos_categorias')->insert(['pk_evento_categoria' => 7, 'carrera' => 1]);
        $customer = $this->createCustomer();
        $purchaseId = $this->paidPurchase($customer->pk_usuario, 2);

        $v2 = DB::table('evento_boleto_carrera')->insertGetId([
            'pk_evento_compra' => $purchaseId, 'pk_evento_funcion_boleto' => 1, 'nombre' => 'Luis Pérez',
            'correo' => 'luis@gmail.com', 'telefono' => '9931112233', 'fecha_nacimiento' => '1990-01-01',
            'nombre_emergencia' => 'Rosa Pérez', 'telefono_emergencia' => '9934445566', 'num_participante' => 0,
        ]);
        $this->answer($v2, 1, 'Nombre completo', 'Luis Pérez', 1);
        $this->answer($v2, 2, 'Talla de playera', 'M', 2);
        $this->answer($v2, 3, 'Tipo de sangre', 'O+', 3);
        $this->answer($v2, 4, 'Correo electrónico', 'luis@gmail.com', 4);
        $this->answer($v2, 5, 'Fecha de nacimiento', '1990-01-01', 5);

        DB::table('evento_boleto_carrera')->insert([
            'pk_evento_compra' => $purchaseId, 'pk_evento_funcion_boleto' => null, 'nombre' => 'Marta Ruiz',
            'telefono' => '9937778899', 'talla' => 2, 'tipo_sangre' => 4, 'genero' => 2,
            'nombre_emergencia' => 'Juan Ruiz', 'telefono_emergencia' => '9930001122', 'num_participante' => 15,
        ]);

        $this->get(route('ticket.shared', 'RACE1'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Profile/Ticket')
            ->where('event.isRace', true)
            ->where('tickets.0.locality', 'Preferente')
            ->where('tickets.0.runner', [
                'name' => 'Luis Pérez',
                'number' => null,
                'phone' => '9931112233',
                'emergency' => ['name' => 'Rosa Pérez', 'phone' => '9934445566'],
                'details' => [
                    ['label' => 'Talla de playera', 'value' => 'M'],
                    ['label' => 'Tipo de sangre', 'value' => 'O+'],
                ],
            ])
            ->where('tickets.1.runner', [
                'name' => 'Marta Ruiz',
                'number' => 15,
                'phone' => '9937778899',
                'emergency' => ['name' => 'Juan Ruiz', 'phone' => '9930001122'],
                'details' => [
                    ['label' => 'Talla playera', 'value' => 'Mediana'],
                    ['label' => 'Tipo de sangre', 'value' => 'O+'],
                    ['label' => 'Género', 'value' => 'Femenino'],
                ],
            ])
        );
    }

    public function test_non_race_pass_has_no_runner(): void
    {
        $this->seedSeatMapEvent();
        $customer = $this->createCustomer();
        $this->paidPurchase($customer->pk_usuario, 1);

        $this->get(route('ticket.shared', 'RACE1'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('event.isRace', false)
            ->where('tickets.0.runner', null)
        );
    }

    public function test_the_ticket_shows_the_event_address_instead_of_the_venue(): void
    {
        $this->seedSeatMapEvent();
        $customer = $this->createCustomer();
        $this->paidPurchase($customer->pk_usuario, 1);

        $this->get(route('ticket.shared', 'RACE1'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('event.venue', 'Foro')
            ->where('event.place', null)
        );

        DB::table('view_eventos')->update(['direccion_evento' => '  Parque La Choca, Villahermosa  ']);

        $this->get(route('ticket.shared', 'RACE1'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('event.place', 'Parque La Choca, Villahermosa')
        );
    }

    public function test_profile_ticket_links_open_without_logging_in(): void
    {
        $this->seedSeatMapEvent();
        $customer = $this->createCustomer();
        $this->paidPurchase($customer->pk_usuario, 1);

        $this->get('/perfil/boleto/digital/RACE1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Profile/Ticket')
            ->where('owner', false)
        );
        $this->get('/perfil/boleto/carrera/RACE1')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Profile/Ticket'));
        $this->get('/perfil/boleto/digital/NOEXISTE')->assertNotFound();

        $this->actingAs($customer, 'customer')->get('/perfil/boleto/digital/RACE1')
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('owner', true));
        $this->get('/boleto/digital/RACE1')
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Profile/Ticket')->where('owner', true));
        $this->get('/perfil/mis-compras')->assertOk();
    }

    private function paidPurchase(int $customerId, int $tickets): int
    {
        $purchaseId = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => $customerId, 'pk_evento' => 10, 'pk_evento_funcion' => 20,
            'pk_evento_compra_tipo' => 3, 'codigo' => 'RACE1', 'estatus' => 0, 'total_compra' => 500,
        ]);

        for ($i = 0; $i < $tickets; $i++) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30,
                'pk_evento_funcion_boleto_status' => 2, 'pk_evento_compra' => $purchaseId, 'asiento' => 'GENERAL',
            ]);
        }

        return $purchaseId;
    }

    private function answer(int $runnerId, int $questionId, string $question, string $value, int $order): void
    {
        DB::table('cuestionarios_preguntas')->insert(['pk_cuestionario_pregunta' => $questionId, 'pregunta' => $question, 'tipo' => 'texto', 'eliminado' => 0]);
        DB::table('eventos_cuestionarios_preguntas')->insert([
            'pk_evento_cuestionario_pregunta' => $questionId, 'pk_evento' => 10, 'pk_cuestionario_pregunta' => $questionId,
            'obligatoria' => 1, 'orden' => $order, 'eliminado' => 0,
        ]);
        DB::table('evento_boleto_carrera_respuestas')->insert([
            'pk_evento_boleto_carrera' => $runnerId, 'pk_evento_cuestionario_pregunta' => $questionId, 'respuesta' => $value,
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
