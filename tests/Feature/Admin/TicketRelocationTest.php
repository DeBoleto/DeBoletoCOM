<?php

namespace Tests\Feature\Admin;

use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class TicketRelocationTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'boxoffice.enforce_menu_privileges' => false,
            'database.redis.offline' => ['host' => '127.0.0.1', 'port' => 1, 'timeout' => 0.1],
            'checkout.holds_redis_connection' => 'offline',
        ]);
        $this->withoutVite();
        $this->createLegacyCheckoutTables();

        Schema::create('boletos_canjeados', function (Blueprint $table) {
            $table->increments('pk_boleto_canjeado');
            $table->integer('folio_boleto_anterior');
            $table->integer('folio_boleto_actual');
            $table->integer('tipo_canje')->nullable();
        });

        $this->seedSeatMapEvent();
        DB::table('eventos_localidades')->insert(['pk_evento_localidad' => 31, 'pk_evento' => 10, 'evento_localidad' => 'VIP', 'precio' => 800, 'comision' => 20]);

        $this->admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
    }

    public function test_moves_some_tickets_of_a_folio_keeping_the_paid_price(): void
    {
        [$purchase, $first, $second] = $this->purchase(['A1', 'A2']);

        $this->asAdmin()->get("/dashboard/eventos/10/boletos/reubicar/folio/{$purchase}?boleto={$first}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Tickets/Relocate/Select')->has('tickets', 2)->where('selected', $first));

        $this->asAdmin()->post("/dashboard/eventos/10/boletos/reubicar/folio/{$purchase}", ['boletos' => [$first]])
            ->assertRedirect('/dashboard/eventos/10/boletos/reubicar/asientos');

        $this->asAdmin()->get('/dashboard/eventos/10/boletos/reubicar/asientos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('BoxOffice/Shared/PickSeats')->has('functions', 1)->where('maxTickets', 1));

        $this->asAdmin()->post('/dashboard/eventos/10/boletos/reubicar/asientos', ['funcion' => 20, 'localidad' => 31, 'seccion' => 'vip', 'asientos' => ['V1', 'V2']])
            ->assertSessionHasErrors('asientos');

        $this->asAdmin()->post('/dashboard/eventos/10/boletos/reubicar/asientos', ['funcion' => 20, 'localidad' => 31, 'seccion' => 'vip', 'asientos' => ['V2']])
            ->assertRedirect('/dashboard/eventos/10/boletos/reubicar/confirmar');

        $this->asAdmin()->get('/dashboard/eventos/10/boletos/reubicar/confirmar')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Tickets/Relocate/Confirm')
                ->where('newPrice', 800)
                ->where('moves.0.from.seat', 'A1')
                ->where('moves.0.to.locality', 'VIP')
                ->where('moves.0.to.seat', 'V2'));

        $oldCode = DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', $first)->value('codigo');

        $this->asAdmin()->post('/dashboard/eventos/10/boletos/reubicar/confirmar', ['precio' => 'conservar', 'motivo' => 'Junto a su grupo', 'acepto' => true])
            ->assertRedirect("/dashboard/eventos/10/boletos?buscar={$purchase}")
            ->assertSessionHas('success');

        $moved = DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', $first)->first();
        $this->assertSame(31, (int) $moved->pk_evento_localidad);
        $this->assertSame('V2', $moved->asiento);
        $this->assertEquals(500, $moved->precio);
        $this->assertSame(0, (int) $moved->impresion);
        $this->assertNotSame($oldCode, $moved->codigo);
        $this->assertSame((int) $purchase, (int) $moved->pk_evento_compra);

        $untouched = DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', $second)->first();
        $this->assertSame('A2', $untouched->asiento);
        $this->assertSame(30, (int) $untouched->pk_evento_localidad);

        $this->assertDatabaseHas('activity_log', ['event' => 'BOLETO_REUBICADO', 'causer_id' => $this->admin->pk_usuario]);
        $this->assertEquals(1000, DB::table('eventos_compras')->where('pk_evento_compra', $purchase)->value('total_compra'));
    }

    public function test_assigns_the_new_zone_price_and_records_the_difference(): void
    {
        [$purchase, $first, $second] = $this->purchase(['A1', 'A2']);

        $this->selectAndPick($purchase, [$first, $second], 31, 'vip', ['V1', 'V2']);

        $this->asAdmin()->post('/dashboard/eventos/10/boletos/reubicar/confirmar', ['precio' => 'nueva-zona', 'motivo' => 'Ascenso a VIP', 'acepto' => true])
            ->assertSessionHas('success', 'Se reubicaron 2 boletos. Diferencia registrada: $600.00. Ya se pueden reimprimir.');

        $this->assertEquals([800, 800], DB::table('eventos_funciones_boletos')->whereIn('pk_evento_funcion_boleto', [$first, $second])->pluck('precio')->map(fn ($price) => (float) $price)->all());
        $this->assertEquals(['V1', 'V2'], DB::table('eventos_funciones_boletos')->whereIn('pk_evento_funcion_boleto', [$first, $second])->orderBy('pk_evento_funcion_boleto')->pluck('asiento')->all());

        $log = DB::table('activity_log')->where('event', 'BOLETO_REUBICADO')->first();
        $this->assertSame(300, (int) json_decode($log->properties, true)['diferencia']);
    }

    public function test_a_seat_sold_meanwhile_sends_back_to_the_map(): void
    {
        [$purchase, $first] = $this->purchase(['A1']);

        $this->selectAndPick($purchase, [$first], 30, 'pref', ['A3']);
        $this->purchase(['A3']);

        $this->asAdmin()->post('/dashboard/eventos/10/boletos/reubicar/confirmar', ['precio' => 'conservar', 'motivo' => 'Cambio', 'acepto' => true])
            ->assertRedirect('/dashboard/eventos/10/boletos/reubicar/asientos')
            ->assertSessionHas('error');

        $this->assertSame('A1', DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', $first)->value('asiento'));
    }

    public function test_exchanged_or_cancelled_tickets_cannot_be_relocated(): void
    {
        [$purchase, $first, $second] = $this->purchase(['A1', 'A2']);
        DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', $second)->update(['pk_evento_funcion_boleto_status' => 5]);
        DB::table('boletos_canjeados')->insert(['folio_boleto_anterior' => $first, 'folio_boleto_actual' => 999]);

        $this->asAdmin()->post("/dashboard/eventos/10/boletos/reubicar/folio/{$purchase}", ['boletos' => [$first]])
            ->assertSessionHasErrors('boletos');
        $this->asAdmin()->post("/dashboard/eventos/10/boletos/reubicar/folio/{$purchase}", ['boletos' => [$second]])
            ->assertSessionHasErrors('boletos');
        $this->asAdmin()->post('/dashboard/eventos/10/boletos/reubicar/folio/999', ['boletos' => [$first]])
            ->assertSessionHasErrors('boletos');
    }

    protected function stageXml(): string
    {
        return <<<'XML'
<stage>
    <image size="1000"/>
    <sections>
        <section name="Preferente" section_id="pref" locality_id="30" color="#4ecba0">
            <area color="#4ecba0" name="Preferente">
                <vertex x="0" y="0"/><vertex x="100" y="0"/><vertex x="100" y="100"/>
            </area>
            <rows>
                <row y="10" fila="A">
                    <seat seat_id="A1" x="10"/>
                    <seat seat_id="A2" x="20"/>
                    <seat seat_id="A3" x="30"/>
                    <seat seat_id="A4" x="40"/>
                </row>
            </rows>
        </section>
        <section name="VIP" section_id="vip" locality_id="31" color="#22c55e">
            <area color="#22c55e" name="VIP">
                <vertex x="200" y="0"/><vertex x="300" y="0"/><vertex x="300" y="100"/>
            </area>
            <rows>
                <row y="10" fila="V">
                    <seat seat_id="V1" x="210"/>
                    <seat seat_id="V2" x="220"/>
                </row>
            </rows>
        </section>
    </sections>
</stage>
XML;
    }

    private function selectAndPick(int $purchase, array $tickets, int $locality, string $section, array $seats): void
    {
        $this->asAdmin()->post("/dashboard/eventos/10/boletos/reubicar/folio/{$purchase}", ['boletos' => $tickets])->assertSessionHasNoErrors();
        $this->asAdmin()->post('/dashboard/eventos/10/boletos/reubicar/asientos', ['funcion' => 20, 'localidad' => $locality, 'seccion' => $section, 'asientos' => $seats])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/dashboard/eventos/10/boletos/reubicar/confirmar');
    }

    /**
     * @param  list<string>  $seats
     * @return list<int> Folio de la compra y luego los boletos.
     */
    private function purchase(array $seats): array
    {
        $purchase = DB::table('eventos_compras')->insertGetId([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 1, 'total_compra' => 500 * count($seats),
        ]);

        $tickets = array_map(fn (string $seat) => DB::table('eventos_funciones_boletos')->insertGetId([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_funcion_boleto_status' => 2,
            'pk_evento_compra' => $purchase, 'asiento' => $seat, 'precio' => 500, 'impresion' => 1, 'codigo' => bin2hex(random_bytes(8)),
        ]), $seats);

        return [$purchase, ...$tickets];
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin, 'admin')
            ->withCookie(config('session.cookie'), str_repeat('a', 40))
            ->withSession(['backoffice.menu.admin' => []]);
    }
}
