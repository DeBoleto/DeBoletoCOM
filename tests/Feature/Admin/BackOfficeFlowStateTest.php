<?php

namespace Tests\Feature\Admin;

use App\Modules\BoxOffice\Services\Checkout\CheckoutState;
use App\Modules\BoxOffice\Services\Checkout\CheckoutStore;
use App\Modules\BoxOffice\Services\Checkout\TicketLine;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class BackOfficeFlowStateTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private const SESSION_ID = 'dddddddddddddddddddddddddddddddddddddddd';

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
        $this->seedSeatMapEvent();
        $this->admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
    }

    public function test_the_courtesy_selection_survives_a_background_request_rewriting_the_session(): void
    {
        $this->asAdmin()->get('/dashboard/eventos/cortesias/10')->assertOk();
        $this->asAdmin()->post('/dashboard/eventos/cortesias/10', ['funcion' => 20, 'localidad' => 30, 'seccion' => 'pref', 'asientos' => ['A1']])
            ->assertRedirect('/dashboard/eventos/cortesias/10/confirmar');

        // Una petición del mapa que empezó antes de "Revisar" guarda su copia vieja de la sesión.
        $this->rewriteSessionWithStaleCopy();

        $token = null;
        $this->asAdmin()->get('/dashboard/eventos/cortesias/10/confirmar')
            ->assertInertia(function (Assert $page) use (&$token) {
                $token = $page->component('BoxOffice/Courtesies/Confirm')->toArray()['props']['confirmToken'];
            });

        $this->rewriteSessionWithStaleCopy();

        $this->asAdmin()->post('/dashboard/eventos/cortesias/10/confirmar', ['costo' => 0, 'comentario' => 'Invitados', 'acepto' => true, 'token' => $token])
            ->assertRedirect('/dashboard/eventos/cortesias/10/listo');

        $this->assertSame(['A1'], DB::table('eventos_funciones_boletos')->pluck('asiento')->all());
    }

    public function test_panel_and_box_office_courtesies_do_not_share_their_selection(): void
    {
        $session = app('session.store');
        $session->setId(str_repeat('a', 40));
        $store = app(CheckoutStore::class);
        $state = new CheckoutState(10, 20, PaymentType::Courtesy, [TicketLine::courtesy(30, 'Preferente', 'A1')]);

        $store->for('admin.courtesy')->put($state);

        $this->assertNotNull($store->for('admin.courtesy')->get(10));
        $this->assertNull($store->for('courtesy')->get(10));

        $session->setId(str_repeat('b', 40));
        $this->assertNotNull($store->for('admin.courtesy')->get(10), 'El estado sigue al navegador aunque cambie el id de la sesión.');
    }

    public function test_map_and_flow_routes_process_one_request_per_session_at_a_time(): void
    {
        $routes = [
            'admin.events.courtesies.hold', 'admin.events.courtesies.venue', 'admin.events.courtesies.selection.store', 'admin.events.courtesies.store',
            'admin.tickets.relocate.hold', 'admin.tickets.relocate.venue', 'admin.tickets.relocate.seats.store', 'admin.tickets.relocate.store',
            'boxoffice.courtesies.create.hold', 'boxoffice.courtesies.create.store',
            'boxoffice.tickets.checkout.hold', 'boxoffice.tickets.checkout.selection.store', 'boxoffice.tickets.checkout.confirm',
            'boxoffice.change.hold', 'boxoffice.change.confirm',
        ];

        foreach ($routes as $name) {
            $this->assertSame(10, Route::getRoutes()->getByName($name)?->locksFor(), $name);
        }

        $this->assertNull(Route::getRoutes()->getByName('admin.events.courtesies.zip')->locksFor());
    }

    private function rewriteSessionWithStaleCopy(): void
    {
        $session = app('session')->driver();
        $session->flush();
        $session->getHandler()->write(self::SESSION_ID, serialize([]));
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin, 'admin')
            ->withCookie(config('session.cookie'), self::SESSION_ID)
            ->withSession(['backoffice.menu.admin' => []]);
    }
}
