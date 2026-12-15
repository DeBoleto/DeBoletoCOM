<?php

namespace Tests\Feature\Checkout;

use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Checkout\Queue\VirtualQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class VirtualQueueTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private const PROCESS = '/checkoutprocess/concierto-de-prueba';

    private VirtualQueue $queue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->createRaceRegistrationTables();
        $this->seedSeatMapEvent();

        $this->queue = $this->app->make(VirtualQueue::class);
    }

    public function test_without_a_queue_everyone_picks_seats(): void
    {
        $this->get(self::PROCESS)->assertOk();
        $this->getJson('/compra/10/funciones/20/mapa')->assertOk();
    }

    public function test_with_a_queue_visitors_wait_in_line(): void
    {
        $this->artisan('virtual-queue:set', ['evento' => 10, 'accion' => 'activar', 'valor' => 60])->assertSuccessful();

        $first = $this->get(self::PROCESS)->assertRedirect('/compra/fila/10');
        $this->assertNotNull($this->token($first));

        $this->flushSession();
        $second = $this->get(self::PROCESS)->assertRedirect('/compra/fila/10');

        $this->withCookie('vq_10', $this->token($second))
            ->get('/compra/fila/10')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Checkout/Queue', false)
                ->where('event.name', 'Concierto de prueba')
                ->where('turn.ahead', 1)
                ->where('turn.minutes', 1)
                ->where('turn.number', 2)
                ->where('turn.serving', 1));
    }

    public function test_seat_calls_without_a_pass_answer_429(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);

        $this->postJson('/compra/10/asientos', ['funcion' => 20, 'localidad' => 30, 'asiento' => 'A1'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'VIRTUAL_QUEUE')
            ->assertJsonPath('redirect', route('checkout.queue', 10));
    }

    public function test_a_released_visitor_returns_to_where_they_were_going(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);

        $token = $this->token($this->get(self::PROCESS.'?funcion=20'));

        $this->withCredentials()->withCookie('vq_10', $token)->getJson('/compra/fila/10/estado')
            ->assertOk()
            ->assertJson(['status' => 'waiting', 'ahead' => 0, 'number' => 1, 'serving' => 1]);

        $this->artisan('virtual-queue:release')->assertSuccessful();

        $this->withCredentials()->withCookie('vq_10', $token)->getJson('/compra/fila/10/estado')
            ->assertJson(['status' => 'active', 'redirect' => self::PROCESS.'?funcion=20']);

        $this->withCookie('vq_10', $token)->get(self::PROCESS)->assertOk();
    }

    public function test_each_release_lets_in_a_sixth_of_the_rate(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 12);

        foreach (range(1, 5) as $ignored) {
            $this->queue->enter(10, null);
        }

        $this->assertSame(['released' => 2, 'dropped' => 0], $this->queue->release(10, 2));
        $this->artisan('virtual-queue:release')->assertSuccessful();

        $this->assertSame(['waiting' => 1, 'active' => 4], $this->queue->counts(10));
    }

    public function test_visitors_who_stop_waiting_lose_their_place(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);
        $gone = $this->queue->enter(10, null);
        $this->travel(2)->minutes();
        $staying = $this->queue->enter(10, null);

        $this->travel(2)->minutes();
        $this->queue->enter(10, $staying['token']);

        $this->assertSame(['released' => 1, 'dropped' => 1], $this->queue->release(10, 5));
        $this->assertSame('active', $this->queue->enter(10, $staying['token'])['status']);
        $this->assertSame('waiting', $this->queue->enter(10, $gone['token'])['status']);
    }

    public function test_the_pass_expires(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);
        $pass = $this->queue->enter(10, null);
        $this->queue->release(10, 1);

        $this->travel(16)->minutes();

        $this->withCookie('vq_10', $pass['token'])->get(self::PROCESS)->assertRedirect('/compra/fila/10');
    }

    public function test_payment_is_never_queued(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);

        $response = $this->get('/compra/10/pago');

        $this->assertStringNotContainsString('/compra/fila/', (string) $response->headers->get('Location'));
    }

    public function test_turning_the_queue_off_lets_everyone_in(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);
        $this->get(self::PROCESS)->assertRedirect('/compra/fila/10');

        $this->artisan('virtual-queue:set', ['evento' => 10, 'accion' => 'desactivar'])->assertSuccessful();

        $this->get('/compra/fila/10')->assertRedirect(self::PROCESS);
        $this->get(self::PROCESS)->assertOk();
    }

    public function test_visitors_from_the_full_map_return_to_the_full_map(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);

        $token = $this->token($this->get('/eventos/mapa/10?function=20')->assertRedirect('/compra/fila/10'));
        $this->queue->release(10, 1);

        $this->withCookie('vq_10', $token)->get('/compra/fila/10')->assertRedirect('/eventos/mapa/10?function=20');
        $this->withCookie('vq_10', $token)->get('/eventos/mapa/10?function=20')->assertOk();
    }

    public function test_inertia_visits_remember_where_they_were_going(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);

        $version = app(HandleInertiaRequests::class)->version(request());
        $token = $this->token($this->get(self::PROCESS.'?function=20', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version, 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertRedirect('/compra/fila/10'));
        $this->queue->release(10, 1);

        $this->withCredentials()->withCookie('vq_10', $token)->getJson('/compra/fila/10/estado')
            ->assertJson(['status' => 'active', 'redirect' => self::PROCESS.'?function=20']);
    }

    public function test_turning_the_queue_off_sends_waiting_visitors_where_they_were_going(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);
        $token = $this->token($this->get(self::PROCESS.'?function=20'));

        $this->queue->disable(10);

        $this->withCredentials()->withCookie('vq_10', $token)->getJson('/compra/fila/10/estado')
            ->assertJson(['status' => 'active', 'redirect' => self::PROCESS.'?function=20']);
    }

    public function test_seat_calls_never_become_the_destination(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);

        $token = $this->token($this->getJson('/compra/10/funciones/20/mapa')->assertStatus(429));
        $this->queue->release(10, 1);

        $this->withCredentials()->withCookie('vq_10', $token)->getJson('/compra/fila/10/estado')
            ->assertJson(['status' => 'active', 'redirect' => route('checkout.map', 10)]);
    }

    public function test_seat_calls_from_the_map_return_to_that_map(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);

        $token = $this->token($this->getJson('/compra/10/funciones/20/mapa', ['Referer' => url('/eventos/mapa/10?function=20')])->assertStatus(429));
        $this->queue->release(10, 1);

        $this->withCookie('vq_10', $token)->get('/compra/fila/10')->assertRedirect('/eventos/mapa/10?function=20');
    }

    public function test_a_failed_redirect_still_returns_to_the_map(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);

        $token = $this->token($this->get('/eventos/mapa/10?function=20'));
        $this->queue->release(10, 1);

        $this->withCredentials()->withCookie('vq_10', $token)->getJson('/compra/fila/10/estado')
            ->assertJson(['status' => 'active', 'redirect' => '/eventos/mapa/10?function=20']);
        $this->withCookie('vq_10', $token)->get('/compra/fila/10')->assertRedirect('/eventos/mapa/10?function=20');
        $this->withCredentials()->withCookie('vq_10', $token)->getJson('/compra/fila/10/estado')
            ->assertJson(['status' => 'active', 'redirect' => '/eventos/mapa/10?function=20']);
    }

    public function test_without_a_saved_page_the_queue_leads_to_the_event_map(): void
    {
        $this->queue->enable(10, 'concierto-de-prueba', 'Concierto de prueba', 30);
        $pass = $this->queue->enter(10, null);
        $this->queue->release(10, 1);

        $this->withCookie('vq_10', $pass['token'])->get('/compra/fila/10')->assertRedirect(route('checkout.map', 10));
    }

    private function token(TestResponse $response): ?string
    {
        return $response->getCookie('vq_10')?->getValue();
    }
}
