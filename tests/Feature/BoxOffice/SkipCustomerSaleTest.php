<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class SkipCustomerSaleTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $seller;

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
        $this->createCashRegisterTables();
        $this->seedSeatMapEvent();

        $this->seller = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'taquilla@deboleto.mx']);
        DB::table('cajas_aperturas')->insert([
            'pk_usuario' => $this->seller->pk_usuario, 'estatus' => 1, 'apertura_fecha' => now()->toDateTimeString(), 'monto_apertura' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_sale_for_a_function_of_today_can_skip_the_customer_and_stays_with_the_seller(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 10:00:00', 'America/Mexico_City'));

        $this->select()->assertSessionHasNoErrors();
        $this->as()->get('/boxoffice/tickets/checkout/10/seleccion')
            ->assertInertia(fn (Assert $page) => $page->where('payment.canSkipCustomer', true));

        $this->as()->post('/boxoffice/tickets/checkout/10/confirmar', ['acepto' => true, 'token' => (string) Str::uuid(), 'omitir_cliente' => true])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/boxoffice/tickets/checkout/10/venta-registrada');

        $this->assertSame($this->seller->pk_usuario, (int) DB::table('eventos_compras')->value('pk_usuario'));
        $this->assertSame(1, Usuarios::query()->count());
    }

    public function test_saving_with_the_customer_data_keeps_assigning_the_customer(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 10:00:00', 'America/Mexico_City'));

        $this->select()->assertSessionHasNoErrors();
        $this->as()->post('/boxoffice/tickets/checkout/10/confirmar', ['acepto' => true, 'token' => (string) Str::uuid(), 'telefono' => '9931234567'])
            ->assertSessionHasNoErrors();

        $customer = Usuarios::query()->where('telefono', '9931234567')->sole();
        $this->assertSame($customer->pk_usuario, (int) DB::table('eventos_compras')->value('pk_usuario'));

        $this->as()->post('/boxoffice/tickets/checkout/10/terminar', ['otra_venta' => true]);
        $this->select('A2')->assertSessionHasNoErrors();
        $this->as()->post('/boxoffice/tickets/checkout/10/confirmar', ['acepto' => true, 'token' => (string) Str::uuid()])
            ->assertSessionHasErrors('telefono');
    }

    public function test_the_customer_cannot_be_skipped_for_a_function_of_another_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 23:00:00', 'America/Mexico_City'));

        $this->select()->assertSessionHasNoErrors();
        $this->as()->get('/boxoffice/tickets/checkout/10/seleccion')
            ->assertInertia(fn (Assert $page) => $page->where('payment.canSkipCustomer', false));

        $this->as()->post('/boxoffice/tickets/checkout/10/confirmar', ['acepto' => true, 'token' => (string) Str::uuid(), 'omitir_cliente' => true])
            ->assertSessionHasErrors('telefono');

        $this->assertSame(0, DB::table('eventos_compras')->count());
    }

    private function as()
    {
        return $this->actingAs($this->seller, 'boxoffice')
            ->withCookie(config('session.cookie'), str_repeat('b', 40))
            ->withSession(['backoffice.menu.boxoffice' => []]);
    }

    private function select(string $seat = 'A1')
    {
        return $this->as()->post('/boxoffice/tickets/checkout/10/seleccion', ['funcion' => 20, 'tipo_pago' => 1, 'localidad' => 30, 'seccion' => 'pref', 'asientos' => [$seat]]);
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
