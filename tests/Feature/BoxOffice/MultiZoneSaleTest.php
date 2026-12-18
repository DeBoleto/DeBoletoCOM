<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Services\Checkout\CheckoutStore;
use App\Modules\BoxOffice\Services\Checkout\TicketLine;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class MultiZoneSaleTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $seller;

    protected function setUp(): void
    {
        parent::setUp();

        config(['boxoffice.enforce_menu_privileges' => false]);

        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->createCashRegisterTables();
        $this->seedSeatMapEvent();
        $this->addGeneralZone();

        $this->seller = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'taquilla@deboleto.mx']);
        $this->withCookie(config('session.cookie'), str_repeat('m', 40));
        DB::table('cajas_aperturas')->insert([
            'pk_usuario' => $this->seller->pk_usuario, 'estatus' => 1, 'apertura_fecha' => now()->toDateTimeString(), 'monto_apertura' => 0,
        ]);
    }

    public function test_a_sale_can_mix_seats_and_general_admission_from_several_zones(): void
    {
        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/seleccion', $this->selection())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/boxoffice/tickets/checkout/10/seleccion');

        $state = app(CheckoutStore::class)->get(10);

        $this->assertNull($state->localityId);
        $this->assertSame([30 => null, 31 => 50], $state->capacities);
        $this->assertSame(['A1', 'A2', 'NA_NA0', 'NA_NA1'], array_map(fn (TicketLine $line) => $line->seat, $state->lines));
        $this->assertSame([500.0, 500.0, 200.0, 200.0], array_map(fn (TicketLine $line) => (float) $line->price, $state->lines));

        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/confirmar', ['acepto' => true, 'token' => (string) Str::uuid(), 'telefono' => '9931234567'])
            ->assertRedirect('/boxoffice/tickets/checkout/10/venta-registrada');

        $issued = EventosFuncionesBoletos::query()->orderBy('pk_evento_localidad')->orderBy('asiento')->get(['pk_evento_localidad', 'asiento']);

        $this->assertSame([30, 30, 31, 31], $issued->pluck('pk_evento_localidad')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['A1', 'A2'], $issued->where('pk_evento_localidad', 30)->pluck('asiento')->values()->all());
    }

    public function test_the_payment_opens_even_if_a_map_request_lands_in_between(): void
    {
        $this->createPrivilegeTables();
        $this->withSession(['backoffice.menu.boxoffice' => []]);
        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/seleccion', $this->selection())
            ->assertRedirect('/boxoffice/tickets/checkout/10/seleccion');

        // El mapa sigue haciendo peticiones en segundo plano antes de cargar la página.
        $this->actingAs($this->seller, 'boxoffice')->get('/boxoffice/tickets/checkout/10/asientos/mapa?funcion=20');

        $this->actingAs($this->seller, 'boxoffice')->get('/boxoffice/tickets/checkout/10/seleccion')
            ->assertInertia(fn (Assert $page) => $page->where('payment', fn ($payment) => $payment !== null));

        $this->actingAs($this->seller, 'boxoffice')->get('/boxoffice/tickets/checkout/10/seleccion')
            ->assertInertia(fn (Assert $page) => $page->where('payment', null));
    }

    public function test_a_second_sale_also_opens_the_payment(): void
    {
        $this->createPrivilegeTables();
        $this->withSession(['backoffice.menu.boxoffice' => []]);
        $this->actingAs($this->seller, 'boxoffice')->post('/boxoffice/tickets/checkout/10/seleccion', $this->selection());
        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/confirmar', ['acepto' => true, 'token' => (string) Str::uuid(), 'telefono' => '9931234567'])
            ->assertRedirect('/boxoffice/tickets/checkout/10/venta-registrada');
        $this->actingAs($this->seller, 'boxoffice')->post('/boxoffice/tickets/checkout/10/finalizar', ['otra_venta' => true])
            ->assertRedirect('/boxoffice/tickets/checkout/10');
        $this->actingAs($this->seller, 'boxoffice')->get('/boxoffice/tickets/checkout/10')->assertRedirect('/boxoffice/tickets/checkout/10/seleccion');

        $this->actingAs($this->seller, 'boxoffice')->post('/boxoffice/tickets/checkout/10/seleccion', $this->selection(['A3', 'A4']))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->seller, 'boxoffice')->get('/boxoffice/tickets/checkout/10/asientos/mapa?funcion=20');
        $this->actingAs($this->seller, 'boxoffice')->get('/boxoffice/tickets/checkout/10/seleccion')
            ->assertInertia(fn (Assert $page) => $page->where('payment', fn ($payment) => $payment !== null));
    }

    public function test_a_zone_cannot_be_repeated_in_the_same_sale(): void
    {
        $selection = $this->selection();
        $selection['secciones'][1] = ['localidad' => 30, 'seccion' => 'pref', 'asientos' => ['A3']];

        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/seleccion', $selection)
            ->assertSessionHasErrors('secciones');
    }

    public function test_every_zone_needs_tickets(): void
    {
        $selection = $this->selection();
        $selection['secciones'][1]['cantidad'] = null;

        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/seleccion', $selection)
            ->assertSessionHasErrors('asientos');
    }

    public function test_the_ticket_limit_counts_every_zone(): void
    {
        config(['boxoffice.max_tickets_per_sale' => 3]);

        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/seleccion', $this->selection())
            ->assertSessionHasErrors('asientos');

        $this->assertNull(app(CheckoutStore::class)->get(10));
    }

    public function test_a_single_zone_sale_keeps_its_original_shape(): void
    {
        $this->actingAs($this->seller, 'boxoffice')
            ->post('/boxoffice/tickets/checkout/10/seleccion', [
                'funcion' => 20, 'tipo_pago' => 1, 'localidad' => 30, 'seccion' => 'pref', 'asientos' => ['A1'],
            ])
            ->assertSessionHasNoErrors();

        $state = app(CheckoutStore::class)->get(10);

        $this->assertSame(30, $state->localityId);
        $this->assertSame('pref', $state->sectionId);
        $this->assertSame([], $state->capacities);
    }

    private function selection(array $seats = ['A1', 'A2']): array
    {
        return ['funcion' => 20, 'tipo_pago' => 1, 'secciones' => [
            ['localidad' => 30, 'seccion' => 'pref', 'asientos' => $seats],
            ['localidad' => 31, 'seccion' => 'gen', 'cantidad' => 2],
        ]];
    }

    private function addGeneralZone(): void
    {
        DB::table('eventos_localidades')->insert([
            'pk_evento_localidad' => 31, 'pk_evento' => 10, 'evento_localidad' => 'General',
            'precio' => 200, 'comision' => 10, 'comisionWeb' => 20,
        ]);

        $general = <<<'XML'
        <section name="General" section_id="gen" locality_id="31" color="#3b82f6" capacity="50">
            <area color="#3b82f6" name="General">
                <vertex x="0" y="200"/><vertex x="100" y="200"/><vertex x="100" y="300"/>
            </area>
        </section>
    </sections>
XML;

        DB::table('view_eventos')->update(['escenario_xml' => str_replace('</sections>', $general, $this->stageXml())]);
    }

    private function createCashRegisterTables(): void
    {
        Schema::create('cajas_aperturas', function (Blueprint $table) {
            $table->increments('pk_caja_apertura');
            $table->integer('pk_usuario');
            $table->string('caja')->nullable();
            $table->integer('estatus');
            $table->dateTime('apertura_fecha');
            $table->decimal('monto_apertura', 14, 2)->default(0);
            $table->dateTime('cierre_fecha')->nullable();
            $table->integer('revision_estatus')->default(0);
            $table->integer('creacion_pk_usuario')->nullable();
            $table->dateTime('creacion_fecha')->nullable();
            $table->integer('modificacion_pk_usuario')->nullable();
            $table->dateTime('modificacion_fecha')->nullable();
            $table->boolean('eliminado')->default(0);
        });

        Schema::create('cajas_aperturas_compras', function (Blueprint $table) {
            $table->increments('pk_caja_apertura_compra');
            $table->integer('pk_caja_apertura');
            $table->integer('pk_evento_compra');
            $table->integer('creacion_pk_usuario')->nullable();
            $table->dateTime('creacion_fecha')->nullable();
        });
    }

    private function createPrivilegeTables(): void
    {
        Schema::create('privilegios', function (Blueprint $table) {
            $table->integer('pk_privilegio')->primary();
            $table->integer('pk_privilegio_categoria')->nullable();
            $table->integer('menu')->default(0);
            $table->integer('activo')->default(1);
            $table->integer('menu_orden')->default(0);
        });
        Schema::create('usuarios_privilegios', function (Blueprint $table) {
            $table->integer('pk_usuario');
            $table->integer('pk_privilegio');
        });
    }
}
