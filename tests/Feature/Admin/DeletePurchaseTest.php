<?php

namespace Tests\Feature\Admin;

use App\Modules\Dashboard\Services\TicketAdministration;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class DeletePurchaseTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['boxoffice.enforce_menu_privileges' => false]);
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();
        $this->createCashRegisterPurchases();
    }

    public function test_the_purchase_info_and_deletion_remove_all_its_tickets(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        $this->purchase(1, ['A1', 'A2']);
        $this->purchase(2, ['A3']);

        $this->asAdmin($admin)->getJson('/dashboard/eventos/folios/1')
            ->assertOk()
            ->assertExactJson(['id' => 1, 'event' => 'Concierto de prueba', 'tickets' => 2, 'payment' => 'Terminal bancaria']);

        $this->asAdmin($admin)->delete('/dashboard/eventos/folios/1')
            ->assertRedirect()
            ->assertSessionHas('success', 'Se ha eliminado la compra 1 con 2 boletos registrados.');

        $this->assertDatabaseMissing('eventos_compras', ['pk_evento_compra' => 1]);
        $this->assertSame(0, DB::table('eventos_funciones_boletos')->where('pk_evento_compra', 1)->count());
        $this->assertSame(1, DB::table('eventos_funciones_boletos')->where('pk_evento_compra', 2)->count());
        $this->assertDatabaseHas('activity_log', ['event' => 'COMPRA_ELIMINADA', 'causer_id' => $admin->pk_usuario]);
        $this->assertSame(2, DB::table('activity_log')->where('event', 'TICKET_ELIMINADO')->count());
    }

    public function test_box_office_sales_are_removed_from_the_cash_register_before_deleting(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        $this->purchase(1, ['A1', 'A2']);
        $this->purchase(2, ['A3']);
        DB::table('cajas_aperturas_compras')->insert([
            ['pk_caja_apertura' => 5, 'pk_evento_compra' => 1],
            ['pk_caja_apertura' => 5, 'pk_evento_compra' => 2],
        ]);

        $this->asAdmin($admin)->delete('/dashboard/eventos/folios/1')
            ->assertRedirect()
            ->assertSessionHas('success', 'Se ha eliminado la compra 1 con 2 boletos registrados.');

        $this->assertDatabaseMissing('eventos_compras', ['pk_evento_compra' => 1]);
        $this->assertDatabaseMissing('cajas_aperturas_compras', ['pk_evento_compra' => 1]);
        $this->assertDatabaseHas('cajas_aperturas_compras', ['pk_evento_compra' => 2]);

        $log = DB::table('activity_log')->where('event', 'COMPRA_ELIMINADA')->first();
        $this->assertSame(5, json_decode($log->properties, true)['caja'][0]['pk_caja_apertura']);
    }

    public function test_deleting_the_last_ticket_of_a_box_office_sale_removes_it_from_the_cash_register(): void
    {
        $this->purchase(1, ['A1']);
        DB::table('cajas_aperturas_compras')->insert(['pk_caja_apertura' => 5, 'pk_evento_compra' => 1]);
        $ticket = EventosFuncionesBoletos::query()->where('pk_evento_compra', 1)->firstOrFail();

        app(TicketAdministration::class)
            ->delete($ticket, $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']));

        $this->assertDatabaseMissing('eventos_compras', ['pk_evento_compra' => 1]);
        $this->assertDatabaseMissing('cajas_aperturas_compras', ['pk_evento_compra' => 1]);
    }

    public function test_unknown_folios_are_reported(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);

        $this->asAdmin($admin)->getJson('/dashboard/eventos/folios/99')
            ->assertNotFound()
            ->assertJson(['message' => 'No existe la compra con folio 99.']);
        $this->asAdmin($admin)->delete('/dashboard/eventos/folios/99')->assertNotFound();
    }

    public function test_guests_cannot_delete_purchases(): void
    {
        $this->purchase(1, ['A1']);

        $this->delete('/dashboard/eventos/folios/1')->assertRedirect();
        $this->assertDatabaseHas('eventos_compras', ['pk_evento_compra' => 1]);
    }

    private function createCashRegisterPurchases(): void
    {
        Schema::create('cajas_aperturas_compras', function (Blueprint $table) {
            $table->increments('pk_caja_apertura_compra');
            $table->integer('pk_caja_apertura');
            $table->integer('pk_evento_compra');
            $table->integer('creacion_pk_usuario')->nullable();
            $table->dateTime('creacion_fecha')->nullable();
        });
    }

    private function asAdmin($admin): static
    {
        return $this->actingAs($admin, 'admin')->withSession(['backoffice.menu.admin' => []]);
    }

    private function purchase(int $id, array $seats): void
    {
        DB::table('eventos_compras')->insert(['pk_evento_compra' => $id, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 2]);

        foreach ($seats as $seat) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $id,
                'pk_evento_funcion_boleto_status' => 2, 'asiento' => $seat, 'precio' => 500, 'cortesia' => 0,
            ]);
        }
    }
}
