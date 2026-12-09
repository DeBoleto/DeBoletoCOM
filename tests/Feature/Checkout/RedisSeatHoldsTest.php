<?php

namespace Tests\Feature\Checkout;

use App\Modules\Checkout\Support\RedisSeatLocks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class RedisSeatHoldsTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();
    }

    public function test_holds_live_only_in_redis(): void
    {
        $this->actingAs($this->createCustomer(), 'customer');

        $this->hold('A1')->assertOk()->assertJsonPath('status', 'held');

        $this->assertSame(['A1'], $this->seatLocks->seats('Preferente'));
        $this->assertSame(0, DB::table('eventos_reserva_boleto')->count());

        $this->getJson('/compra/10/funciones/20/secciones/pref')->assertJsonPath('statuses.A1', 'mio');

        $this->hold('A1', 'liberar')->assertOk();
        $this->assertSame([], $this->seatLocks->seats());
    }

    public function test_seats_held_by_others_show_as_in_process(): void
    {
        $this->seatLocks->hold(20, 'Preferente', ['A2'], 'otra-sesion', 10, $this->inMinutes(5));
        $this->actingAs($this->createCustomer(), 'customer');

        $this->getJson('/compra/10/funciones/20/secciones/pref')->assertJsonPath('statuses.A2', 'proceso');
        $this->hold('A2')->assertStatus(409);
    }

    public function test_a_sold_seat_is_not_held(): void
    {
        DB::table('eventos_funciones_boletos')->insert([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30,
            'pk_evento_funcion_boleto_status' => 1, 'asiento' => 'A1',
        ]);
        $this->actingAs($this->createCustomer(), 'customer');

        $this->hold('A1')->assertStatus(409)->assertJsonPath('message', 'El asiento A1 ya no está disponible. Elige otro.');

        $this->assertSame([], $this->seatLocks->seats());
    }

    public function test_expired_holds_are_swept(): void
    {
        $this->actingAs($this->createCustomer(), 'customer');
        $this->hold('A1')->assertOk();

        $this->seatLocks->age(8 * 60000);
        $this->artisan('checkout:sweep-holds')->assertSuccessful();

        $this->assertSame([], $this->seatLocks->seats());
        $this->getJson('/compra/10/funciones/20/secciones/pref')->assertJsonMissingPath('statuses.A1');
    }

    public function test_seats_cannot_be_held_while_redis_is_down(): void
    {
        config([
            'database.redis.offline' => ['host' => '127.0.0.1', 'port' => 1, 'timeout' => 0.1],
            'checkout.holds_redis_connection' => 'offline',
        ]);
        $this->app->instance(RedisSeatLocks::class, new RedisSeatLocks);
        $this->actingAs($this->createCustomer(), 'customer');

        $this->hold('A1')
            ->assertStatus(409)
            ->assertJsonPath('message', 'No pudimos apartar los asientos en este momento. Intenta de nuevo.');

        $this->getJson('/compra/10/funciones/20/secciones/pref')->assertOk();
        $this->assertSame(0, DB::table('eventos_reserva_boleto')->count());
    }

    private function hold(string $seat, string $action = 'apartar')
    {
        return $this->postJson('/compra/10/asientos', ['funcion' => 20, 'seccion' => 'pref', 'asiento' => $seat, 'accion' => $action]);
    }

    private function inMinutes(int $minutes): int
    {
        return (int) (microtime(true) * 1000) + $minutes * 60000;
    }
}
