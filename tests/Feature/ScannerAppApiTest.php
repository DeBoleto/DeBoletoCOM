<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class ScannerAppApiTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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
        Schema::create('bonos_accesos', function (Blueprint $table) {
            $table->increments('pk');
            $table->string('folio');
            $table->boolean('escaneado')->default(0);
            $table->boolean('extraviado')->default(0);
        });

        DB::table('eventos_funciones_boletos')->insert([
            ['pk_evento_funcion_boleto' => 504884, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_funcion_boleto_status' => 2, 'asiento' => 'A1', 'codigo_digital' => null],
            ['pk_evento_funcion_boleto' => 504885, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_funcion_boleto_status' => 2, 'asiento' => 'NA_NA1', 'codigo_digital' => 'efcd369c-6767-402d-8604-4cd6bbbd084a'],
        ]);
    }

    public function test_a_transferred_ticket_is_refused(): void
    {
        DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', 504884)->update(['pk_evento_funcion_boleto_status' => 8]);

        $this->counter(['qr_data' => '504884', 'id_evento' => 10])
            ->assertOk()
            ->assertJson(['success' => false, 'message' => 'Este boleto fue transferido.']);

        $this->assertDatabaseMissing('eventos_contador_boletos', ['pk_evento_funcion_boleto' => 504884]);
    }

    public function test_a_ticket_is_registered_once_without_login(): void
    {
        $this->counter(['qr_data' => '504884', 'id_evento' => 10])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'El codigo registrado con exito.',
                'message_extra' => '',
                'data' => ['folio' => '504884', 'evento' => 'Concierto de prueba'],
            ]);

        $this->assertDatabaseHas('eventos_contador_boletos', ['pk_evento_funcion_boleto' => 504884, 'creacion_pk_usuario' => 107078]);
        $this->assertSame(1, (int) DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', 504884)->value('escaneado'));

        $this->counter(['qr_data' => '504884', 'id_evento' => 10])
            ->assertExactJson([
                'success' => false,
                'message' => 'El boleto ya fue escaneado.',
                'message_extra' => '',
                'data' => ['evento' => 'Concierto de prueba'],
            ]);
        $this->assertDatabaseCount('eventos_contador_boletos', 1);
    }

    public function test_digital_codes_work_and_tickets_must_belong_to_the_event(): void
    {
        $this->counter(['qr_data' => 'efcd369c-6767-402d-8604-4cd6bbbd084a', 'id_evento' => 10])
            ->assertJson(['success' => true]);

        $this->counter(['qr_data' => '504884', 'id_evento' => 11])
            ->assertJson(['success' => false, 'message' => 'El codigo del boleto ingresado no existe.', 'data' => null]);

        $this->counter(['qr_data' => 'ffff-0000', 'id_evento' => 10])
            ->assertJson(['success' => false, 'message' => 'El codigo del boleto digital ingresado no existe.']);
    }

    public function test_event_status_rules_match_deboletox(): void
    {
        DB::table('eventos')->update(['pk_evento_status' => 4]);
        $this->counter(['qr_data' => '504884', 'id_evento' => 10])->assertJson(['success' => true]);

        DB::table('eventos')->update(['pk_evento_status' => 3]);
        $this->counter(['qr_data' => 'efcd369c-6767-402d-8604-4cd6bbbd084a', 'id_evento' => 10])
            ->assertJson(['success' => false, 'message' => 'No se pueden registrar boletos de este evento. No disponible.']);
        $this->assertDatabaseCount('eventos_contador_boletos', 1);
    }

    public function test_access_bonds_are_scanned_once_and_lost_ones_are_rejected(): void
    {
        DB::table('bonos_accesos')->insert([
            ['folio' => 'B100', 'escaneado' => 0, 'extraviado' => 0],
            ['folio' => 'B200', 'escaneado' => 0, 'extraviado' => 1],
        ]);

        $this->counter(['qr_data' => 'B100', 'id_evento' => 10])
            ->assertJson(['success' => true, 'data' => ['folio' => 'B100', 'evento' => 'Naranjeros vs Las olmecas']]);
        $this->counter(['qr_data' => 'B100', 'id_evento' => 10])
            ->assertJson(['success' => false, 'message' => 'El boleto ya fue escaneado.']);
        $this->counter(['qr_data' => 'B200', 'id_evento' => 10])
            ->assertJson(['success' => false, 'message' => 'El boleto esta reportado como extraviado.']);

        $this->assertDatabaseCount('eventos_contador_boletos', 0);
    }

    public function test_missing_data_is_answered_as_not_found(): void
    {
        $this->post('/api/app/tickets/counter/', ['qr_data' => '504884', 'id_evento' => 10])->assertOk()->assertJson(['success' => true]);
        $this->counter([])->assertOk()->assertJson(['success' => false, 'data' => null]);
    }

    private function counter(array $data)
    {
        return $this->post('/api/app/tickets/counter', $data);
    }
}
