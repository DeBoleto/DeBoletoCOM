<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class AccessCountTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $seller;

    protected function setUp(): void
    {
        parent::setUp();

        config(['boxoffice.enforce_menu_privileges' => false]);
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();

        Schema::table('eventos_funciones_boletos', function (Blueprint $table) {
            $table->boolean('escaneado')->default(0);
            $table->string('codigo_digital')->nullable();
        });
        Schema::create('eventos_contador_boletos', function (Blueprint $table) {
            $table->increments('pk_evento_contador_boleto');
            $table->integer('pk_evento');
            $table->integer('pk_evento_funcion');
            $table->integer('pk_evento_funcion_boleto');
            $table->dateTime('creacion_fecha')->nullable();
            $table->integer('creacion_pk_usuario')->nullable();
        });

        DB::table('eventos_funciones_boletos')->insert([
            ['pk_evento_funcion_boleto' => 504884, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_funcion_boleto_status' => 2, 'asiento' => 'A1', 'codigo_digital' => null],
            ['pk_evento_funcion_boleto' => 504885, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_funcion_boleto_status' => 2, 'asiento' => 'NA_NA1', 'codigo_digital' => 'efcd369c-6767-402d-8604-4cd6bbbd084a'],
        ]);

        $this->seller = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'acceso@deboleto.mx']);
    }

    public function test_a_printed_ticket_is_registered_once_with_the_legacy_response(): void
    {
        $this->scan('504884')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'El código se registró con éxito.',
                'data' => ['folio' => '504884', 'evento' => 'Concierto de prueba'],
                'ticket' => ['id' => 504884, 'seat' => 'A1'],
                'entered' => 1,
            ]);

        $this->assertSame(1, (int) DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', 504884)->value('escaneado'));
        $this->assertDatabaseCount('eventos_contador_boletos', 1);

        $this->scan('504884')
            ->assertJson(['success' => false, 'data' => ['evento' => 'Concierto de prueba']])
            ->assertJsonPath('message', fn (string $message) => str_starts_with($message, 'El boleto ya fue escaneado'));
        $this->assertDatabaseCount('eventos_contador_boletos', 1);
    }

    public function test_digital_tickets_are_found_by_their_digital_code(): void
    {
        $this->scan('efcd369c-6767-402d-8604-4cd6bbbd084a', 1)
            ->assertJson(['success' => true, 'ticket' => ['id' => 504885, 'seat' => null]]);
    }

    public function test_unknown_codes_and_inactive_events_are_rejected(): void
    {
        $this->scan('999999')->assertJson(['success' => false, 'message' => 'El código del boleto ingresado no existe.', 'data' => null]);

        DB::table('eventos')->update(['pk_evento_status' => 3]);
        $this->scan('504884')->assertJson([
            'success' => false,
            'message' => 'No se pueden registrar boletos de este evento. No disponible.',
            'data' => ['evento' => 'Concierto de prueba'],
        ]);
        $this->assertDatabaseCount('eventos_contador_boletos', 0);
    }

    private function scan(string $code, int $type = 2)
    {
        return $this->actingAs($this->seller, 'boxoffice')->getJson("/boxoffice/tickets-count/get-boleto/{$code}/{$type}");
    }
}
