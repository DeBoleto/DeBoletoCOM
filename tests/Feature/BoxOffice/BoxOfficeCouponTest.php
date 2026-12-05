<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Services\Checkout\CheckoutStore;
use App\Modules\BoxOffice\Services\Checkout\TicketLine;
use App\Modules\Orders\Models\EventoCodigoPromocion;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class BoxOfficeCouponTest extends TestCase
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

    public function test_a_percentage_code_discounts_the_paid_tickets_after_the_promotion(): void
    {
        DB::table('eventos_localidades')->where('pk_evento_localidad', 30)->update(['promocion' => 1]);
        $this->code('PROMO10', EventoCodigoPromocion::TYPE_PERCENTAGE, 10);

        $this->select(['asientos' => ['A1', 'A2', 'A3', 'A4'], 'codigo' => 'PROMO10'])->assertSessionHasNoErrors();

        $state = app(CheckoutStore::class)->get(10);
        $paid = array_values(array_filter($state->lines, fn (TicketLine $line) => ! $line->courtesy));

        $this->assertSame(2, $state->courtesyCount());
        $this->assertSame([450.0, 450.0], array_map(fn (TicketLine $line) => (float) $line->price, $paid));
        $this->assertEquals(['id' => 1, 'code' => 'PROMO10', 'description' => '10% de descuento', 'discount' => 100.0], $state->coupon);

        $this->confirm();

        $purchase = DB::table('eventos_compras')->first();
        $this->assertSame(1, (int) $purchase->pk_evento_codigo);
        $this->assertEquals(100, $purchase->total_descuento);
        $this->assertEquals(900, $purchase->total_compra);
        $this->assertEquals([0, 0, 450, 450], DB::table('eventos_funciones_boletos')->orderBy('precio')->pluck('precio')->map(fn ($price) => (float) $price)->all());
    }

    public function test_a_fixed_code_is_spread_over_the_tickets_and_never_goes_below_zero(): void
    {
        $this->code('MENOS300', EventoCodigoPromocion::TYPE_FIXED, 300);
        $this->code('REGALO', EventoCodigoPromocion::TYPE_FIXED, 5000);

        $this->select(['asientos' => ['A1', 'A2'], 'codigo' => 'MENOS300'])->assertSessionHasNoErrors();
        $this->assertSame([350.0, 350.0], array_map(fn (TicketLine $line) => (float) $line->price, app(CheckoutStore::class)->get(10)->lines));

        $this->select(['asientos' => ['A1', 'A2'], 'codigo' => ' REGALO '])->assertSessionHasNoErrors();
        $state = app(CheckoutStore::class)->get(10);
        $this->assertSame([0.0, 0.0], array_map(fn (TicketLine $line) => (float) $line->price, $state->lines));
        $this->assertEquals(1000, $state->coupon['discount']);
    }

    public function test_invalid_codes_and_the_manual_discount_are_rejected(): void
    {
        $this->code('VENCIDO', EventoCodigoPromocion::TYPE_PERCENTAGE, 10, ['fecha_caducidad' => '2020-01-01']);
        $this->code('OTRO', EventoCodigoPromocion::TYPE_PERCENTAGE, 10, ['pk_evento' => 99]);
        $this->code('TRES', EventoCodigoPromocion::TYPE_PERCENTAGE, 10, ['boletos' => 3]);

        foreach (['NOEXISTE', 'VENCIDO', 'OTRO', 'TRES'] as $code) {
            $this->select(['asientos' => ['A1', 'A2'], 'codigo' => $code])->assertSessionHasErrors('codigo');
        }

        $this->select(['asientos' => ['A1', 'A2'], 'codigo' => 'TRES', 'descuento' => 10])
            ->assertSessionHasErrors(['codigo' => 'El código promocional no se combina con el descuento manual. Quita uno de los dos.']);

        $this->assertNull(app(CheckoutStore::class)->get(10));
    }

    public function test_sales_without_a_code_are_unchanged(): void
    {
        $this->select(['asientos' => ['A1']])->assertSessionHasNoErrors();
        $this->confirm();

        $purchase = DB::table('eventos_compras')->first();
        $this->assertNull($purchase->pk_evento_codigo);
        $this->assertEquals(500, $purchase->total_compra);
    }

    private function select(array $data)
    {
        return $this->actingAs($this->seller, 'boxoffice')
            ->withCookie(config('session.cookie'), str_repeat('b', 40))
            ->withSession(['backoffice.menu.boxoffice' => []])
            ->post('/boxoffice/tickets/checkout/10/seleccion', $data + ['funcion' => 20, 'tipo_pago' => 1, 'localidad' => 30, 'seccion' => 'pref']);
    }

    private function confirm(): void
    {
        $this->actingAs($this->seller, 'boxoffice')
            ->withCookie(config('session.cookie'), str_repeat('b', 40))
            ->withSession(['backoffice.menu.boxoffice' => []])
            ->post('/boxoffice/tickets/checkout/10/confirmar', ['acepto' => true, 'token' => (string) Str::uuid(), 'nombre' => 'Ana', 'apellido' => 'López', 'telefono' => '9931234567'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/boxoffice/tickets/checkout/10/venta-registrada');
    }

    private function code(string $code, int $type, float $value, array $attributes = []): void
    {
        DB::table('eventos_codigo_promocion')->insert($attributes + [
            'pk_evento' => 10, 'codigo_promocion' => $code, 'tipo' => $type, 'promocion' => $value, 'fecha_caducidad' => '2099-12-31',
        ]);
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
}
