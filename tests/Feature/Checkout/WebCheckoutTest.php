<?php

namespace Tests\Feature\Checkout;

use App\Modules\Checkout\Events\WebPurchasePaid;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\ChargeStatus;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakePaymentGateway;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class WebCheckoutTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['checkout.transfer_enabled' => true]);
        $this->createLegacyCheckoutTables();
        $this->createRaceRegistrationTables();
        $this->seedSeatMapEvent();

        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);

        Event::fake([WebPurchasePaid::class]);
    }

    public function test_purchase_starts_on_the_process_page(): void
    {
        $this->get('/checkoutprocess/concierto-de-prueba')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Checkout/Process')
                ->where('mode', 'map')
                ->where('function.id', 20)
                ->has('functions', 1)
                ->where('stage.sections.0.sectionId', 'pref')
                ->where('stage.sections.0.available', true)
                ->where('limits.maxTickets', 10));
    }

    public function test_previous_seat_map_url_redirects_to_the_process_page(): void
    {
        $this->get('/evento/concierto-de-prueba/asientos?function=20')
            ->assertStatus(301)
            ->assertRedirect('/checkoutprocess/concierto-de-prueba?function=20');
    }

    public function test_events_with_several_dates_ask_for_one_first(): void
    {
        DB::table('view_eventos_funciones')->insert([
            'pk_evento_funcion' => 21, 'pk_evento' => 10, 'fecha' => '2026-12-13 20:00:00',
            'fecha_natural' => '13 de diciembre de 2026', 'hora_natural' => '20:00', 'cerrado' => 0,
        ]);

        $this->get('/checkoutprocess/concierto-de-prueba')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Checkout/Process')
                ->where('mode', 'function')
                ->where('function', null)
                ->has('functions', 2));

        $this->get('/checkoutprocess/concierto-de-prueba?function=21')
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'map')->where('function.id', 21));

        $this->get('/checkoutprocess/concierto-de-prueba?function=999')
            ->assertRedirect('/checkoutprocess/concierto-de-prueba')
            ->assertSessionHas('error');
    }

    public function test_unknown_or_offline_events_are_not_sold(): void
    {
        $this->get('/checkoutprocess/no-existe')->assertNotFound();

        DB::table('view_eventos')->update(['bool_venta_web' => 0]);
        $this->get('/checkoutprocess/concierto-de-prueba')->assertNotFound();
    }

    public function test_checkout_waits_for_the_online_sale_opening(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-10 15:00:00', 'UTC')); // 9:00 AM en México
        DB::table('eventos')->update(['apertura_venta_web' => '2026-06-10 10:00:00']);

        $this->get('/checkoutprocess/concierto-de-prueba')
            ->assertRedirect('/evento/concierto-de-prueba')
            ->assertSessionHas('error', 'La venta en línea abre el Miércoles 10 de junio a las 10:00 AM.');
        $this->get('/eventos/mapa/10?function=20')->assertRedirect('/evento/concierto-de-prueba');

        Carbon::setTestNow(Carbon::parse('2026-06-10 16:00:00', 'UTC'));
        $this->get('/checkoutprocess/concierto-de-prueba')->assertOk();

        Carbon::setTestNow();
    }

    public function test_guests_are_asked_to_sign_in_before_continuing(): void
    {
        $this->from('/checkoutprocess/concierto-de-prueba')
            ->post('/compra/10/seleccion', $this->selection())
            ->assertRedirect('/checkoutprocess/concierto-de-prueba')
            ->assertSessionHas('auth_required', true);
    }

    public function test_one_purchase_can_combine_several_zones(): void
    {
        $this->addGeneralZone();

        $this->actingAs($this->createCustomer(), 'customer')
            ->post('/compra/10/seleccion', $this->multiZoneSelection())
            ->assertRedirect('/compra/10/pago');

        $this->assertSame(['A1', 'A2'], $this->seatLocks->seats('Preferente'));

        $this->get('/compra/10/pago')
            ->assertInertia(fn (Assert $page) => $page
                ->where('quote.subtotal', 1400)
                ->where('quote.paid', 4)
                ->where('quote.lines.2.label', 'Boleto 1')
                ->where('quote.lines.2.locality', 'General'));

        $this->get('/checkoutprocess/concierto-de-prueba?function=20')
            ->assertInertia(fn (Assert $page) => $page
                ->where('cart.sections.0.sectionId', 'pref')
                ->where('cart.sections.0.seats', ['A1', 'A2'])
                ->where('cart.sections.1.sectionId', 'gen')
                ->where('cart.sections.1.quantity', 2));

        $this->post('/compra/10/pago', ['metodo' => 'transfer', 'acepto' => true]);

        $tickets = EventosFuncionesBoletos::query()->where('pk_evento_compra', EventosCompras::query()->sole()->pk_evento_compra)->get();
        $this->assertSame(['A1', 'A2', 'NA_NA0', 'NA_NA1'], $tickets->pluck('asiento')->sort()->values()->all());
        $this->assertSame([30 => 2, 31 => 2], $tickets->countBy('pk_evento_localidad')->sortKeys()->all());
    }

    public function test_general_zones_show_their_real_availability_beyond_the_ticket_limit(): void
    {
        $this->addGeneralZone(capacity: 50);

        $this->getJson('/compra/10/funciones/20/secciones/gen')->assertOk()->assertJsonPath('remaining', 50);
        $this->getJson('/compra/10/funciones/20/mapa')->assertOk()->assertJsonPath('zones', fn (array $zones) => collect($zones)->contains('remaining', 50));

        DB::table('view_eventos')->update(['sin_estructura' => 1]);
        DB::table('eventos_localidades')->update(['capacidad' => 30]);

        $this->get('/checkoutprocess/concierto-de-prueba')
            ->assertInertia(fn (Assert $page) => $page->where('localities.0.remaining', 30)->where('limits.maxTickets', 10));
    }

    public function test_general_zone_capacity_is_enforced_in_multi_zone_purchases(): void
    {
        $this->addGeneralZone(capacity: 1);

        $this->actingAs($this->createCustomer(), 'customer')
            ->post('/compra/10/seleccion', $this->multiZoneSelection())
            ->assertSessionHasErrors('cantidad');

        $this->assertSame([], $this->seatLocks->seats());
    }

    public function test_ticket_limit_and_holds_cover_every_zone(): void
    {
        config(['checkout.max_tickets' => 3]);
        $this->addGeneralZone();
        $customer = $this->createCustomer();

        $this->actingAs($customer, 'customer')
            ->post('/compra/10/seleccion', $this->multiZoneSelection())
            ->assertSessionHasErrors('asientos');

        $this->postJson('/compra/10/asientos', ['funcion' => 20, 'seccion' => 'pref', 'asiento' => 'A1', 'accion' => 'apartar'])->assertOk();
        $this->postJson('/compra/10/asientos', ['funcion' => 20, 'seccion' => 'pref', 'asiento' => 'A2', 'accion' => 'apartar'])->assertOk();
        $this->postJson('/compra/10/asientos', ['funcion' => 20, 'seccion' => 'pref', 'asiento' => 'A3', 'accion' => 'apartar'])->assertOk();
        $this->postJson('/compra/10/asientos', ['funcion' => 20, 'seccion' => 'pref', 'asiento' => 'A4', 'accion' => 'apartar'])->assertStatus(409);

        $this->post('/compra/10/seleccion', ['funcion' => 20, 'secciones' => [
            ['localidad' => 30, 'seccion' => 'pref', 'asientos' => ['A1']],
            ['localidad' => 31, 'seccion' => 'gen', 'cantidad' => 2],
        ]])->assertRedirect('/compra/10/pago');

        $this->assertSame(['A1'], $this->seatLocks->seats());
    }

    public function test_zone_specific_coupons_only_discount_their_zone(): void
    {
        $this->addGeneralZone();
        DB::table('eventos_codigo_promocion')->insert([
            'pk_evento' => 10, 'pk_localidad' => 31, 'codigo_promocion' => 'GENERAL50', 'tipo' => 2, 'promocion' => 50,
        ]);

        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->multiZoneSelection());

        $this->postJson('/compra/10/cotizacion', ['cupon' => 'GENERAL50'])
            ->assertOk()
            ->assertJsonPath('quote.discount', 50);

        $this->post('/compra/10/pago', ['metodo' => 'transfer', 'acepto' => true, 'cupon' => 'GENERAL50']);

        $prices = EventosFuncionesBoletos::query()->orderBy('asiento')->pluck('precio', 'asiento')->map(fn ($price) => (float) $price)->all();
        $this->assertSame(['A1' => 500.0, 'A2' => 500.0, 'NA_NA0' => 175.0, 'NA_NA1' => 175.0], $prices);
    }

    public function test_selection_prices_tickets_on_the_server_and_holds_seats(): void
    {
        $this->actingAs($this->createCustomer(), 'customer')
            ->post('/compra/10/seleccion', $this->selection() + ['precio' => 1])
            ->assertRedirect('/compra/10/pago');

        $this->assertSame(['A1', 'A2'], $this->seatLocks->seats('Preferente'));

        $this->get('/compra/10/pago')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Checkout/Payment')
                ->where('quote.subtotal', 1000)
                ->where('quote.service', 80)
                ->where('quote.payment', 55.91)
                ->where('quote.delivery', 15)
                ->where('quote.total', 1150.91)
                ->where('whatsappAvailable', true));
    }

    public function test_olmecas_payment_page_does_not_offer_whatsapp(): void
    {
        Schema::create('eventos_categorias', function (Blueprint $table) {
            $table->integer('pk_evento_categoria')->primary();
            $table->boolean('carrera')->default(0);
        });
        DB::table('eventos_categorias')->insert(['pk_evento_categoria' => 1, 'carrera' => 0]);
        DB::table('view_eventos')->where('pk_evento', 10)->update(['pk_evento_categoria' => 1, 'bono' => 0]);

        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection())->assertRedirect('/compra/10/pago');

        $this->get('/compra/10/pago')
            ->assertInertia(fn (Assert $page) => $page->component('Checkout/Payment')->where('whatsappAvailable', false));
    }

    public function test_map_shows_ticket_prices_without_fees_by_default(): void
    {
        $this->get('/checkoutprocess/concierto-de-prueba')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pricesIncludeFees', false)
                ->where('stage.sections.0.price.originalPrice', 500));

        $this->getJson('/compra/10/funciones/20/secciones/pref')->assertJsonPath('price', 500);
    }

    public function test_map_can_show_prices_with_the_deboleto_fee_without_changing_the_charge(): void
    {
        DB::table('eventos')->update(['precio_con_comision' => 1]);

        $this->get('/checkoutprocess/concierto-de-prueba')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pricesIncludeFees', true)
                ->where('stage.sections.0.price.originalPrice', 540));
        $this->get('/eventos/mapa/10?function=20')
            ->assertInertia(fn (Assert $page) => $page->where('pricesIncludeFees', true)->where('stage.sections.0.price.originalPrice', 540));
        $this->getJson('/compra/10/funciones/20/secciones/pref')->assertJsonPath('price', 540);

        DB::table('view_eventos')->update(['pk_evento_comision_tipo' => 1]);
        DB::table('eventos_localidades')->where('pk_evento_localidad', 30)->update(['comisionWeb' => 10]);
        $this->getJson('/compra/10/funciones/20/secciones/pref')->assertJsonPath('price', 550);

        DB::table('view_eventos')->update(['pk_evento_comision_tipo' => 2]);
        DB::table('eventos_localidades')->where('pk_evento_localidad', 30)->update(['comisionWeb' => 40]);
        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection());
        $this->post('/compra/10/pago', $this->cardPayment(), ['X-Inertia' => 'true'])->assertStatus(409);

        $this->assertSame(1135.91, $this->gateway->requests[0]->amount);
    }

    public function test_seats_held_by_another_session_cannot_be_taken(): void
    {
        $this->seatLocks->hold(20, 'Preferente', ['A1'], 'otra-sesion', 10, (int) (microtime(true) * 1000) + 60000);

        $this->getJson('/compra/10/funciones/20/secciones/pref')
            ->assertOk()
            ->assertJsonPath('statuses.A1', 'proceso')
            ->assertJsonPath('price', 500);

        $this->postJson('/compra/10/asientos', ['funcion' => 20, 'seccion' => 'pref', 'asiento' => 'A3', 'accion' => 'apartar'])
            ->assertOk()
            ->assertJsonPath('status', 'local');
        $this->assertSame(['A1'], $this->seatLocks->seats());

        $this->actingAs($this->createCustomer(), 'customer');

        $this->postJson('/compra/10/asientos', ['funcion' => 20, 'seccion' => 'pref', 'asiento' => 'A1', 'accion' => 'apartar'])
            ->assertStatus(409);

        $this->post('/compra/10/seleccion', $this->selection())->assertSessionHas('error');
    }

    public function test_events_without_seat_map_sell_by_quantity_with_parking(): void
    {
        DB::table('view_eventos')->update(['sin_estructura' => 1]);
        DB::table('eventos')->update(['estacionamiento' => 5, 'estacionamiento_precio' => 100, 'estacionamiento_comision' => 10]);
        DB::table('eventos_localidades')->update(['capacidad' => 3]);

        $this->get('/checkoutprocess/concierto-de-prueba')
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'quantities')
                ->where('localities.0.remaining', 3)
                ->where('parking.price', 100));

        $this->actingAs($this->createCustomer(), 'customer');

        $this->post('/compra/10/seleccion', ['funcion' => 20, 'cantidades' => [30 => 4]])->assertSessionHasErrors('cantidades');

        $this->post('/compra/10/seleccion', ['funcion' => 20, 'cantidades' => [30 => 2], 'estacionamiento' => true])
            ->assertRedirect('/compra/10/pago');

        $this->get('/compra/10/pago')
            ->assertInertia(fn (Assert $page) => $page
                ->where('quote.paid', 2)
                ->where('quote.parking.label', 'Estacionamiento'));

        $this->post('/compra/10/pago', ['metodo' => 'transfer', 'acepto' => true]);

        $purchase = EventosCompras::query()->sole();
        $this->assertSame(1, $purchase->estacionamientos()->count());
        $this->assertSame(2, EventosFuncionesBoletos::query()->where('pk_evento_compra', $purchase->pk_evento_compra)->count());
    }

    public function test_card_payment_reserves_seats_until_the_bank_confirms(): void
    {
        $customer = $this->createCustomer();
        $this->actingAs($customer, 'customer')->post('/compra/10/seleccion', $this->selection());

        $this->post('/compra/10/pago', $this->cardPayment(), ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://bank.test/3ds');

        $purchase = EventosCompras::query()->sole();
        $this->assertSame(PurchaseStatus::AwaitingPayment, $purchase->status());
        $this->assertSame(1135.91, $this->gateway->requests[0]->amount);
        $this->assertSame($purchase->codigo, $this->gateway->requests[0]->orderId);
        $this->assertSame([TicketStatus::Pending->value], $this->ticketStatuses($purchase));

        $this->gateway->settle($purchase->pk_openpay, ChargeStatus::Completed);

        $this->get('/compra/confirmacion?id='.$purchase->pk_openpay)->assertRedirect('/compra/'.$purchase->codigo);
        $this->get('/compra/confirmacion?id='.$purchase->pk_openpay)->assertRedirect('/compra/'.$purchase->codigo);

        $purchase->refresh();
        $this->assertSame(PurchaseStatus::Paid, $purchase->status());
        $this->assertSame([TicketStatus::Issued->value], $this->ticketStatuses($purchase));
        $this->assertSame('411111XXXXXX1111', $purchase->getAttribute('tarjeta_numero'));
        $this->assertNull($purchase->pk_stripe);
        $response = json_decode((string) DB::table('eventos_compras_logs')->where('pk_openpay', $purchase->pk_openpay)->value('json_respuesta'), true);
        $this->assertEquals(['id' => $purchase->pk_openpay, 'gateway' => 'openpay', 'status' => 'completed'], array_intersect_key($response, array_flip(['id', 'gateway', 'status'])));
        $this->assertSame([], $this->seatLocks->seats());
        Event::assertDispatchedTimes(WebPurchasePaid::class, 1);

        $this->get('/compra/'.$purchase->codigo)
            ->assertInertia(fn (Assert $page) => $page->component('Checkout/Complete')->where('order.status', 'paid')->missing('order.downloadUrl'));
    }

    #[DataProvider('takenSeatStatuses')]
    public function test_seats_taken_meanwhile_are_not_charged(TicketStatus $status, string $method): void
    {
        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection());

        DB::table('eventos_funciones_boletos')->insert([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30,
            'pk_evento_funcion_boleto_status' => $status->value, 'asiento' => 'A2',
        ]);

        $payment = $method === 'card' ? $this->cardPayment() : ['metodo' => 'transfer', 'acepto' => true];

        $this->post('/compra/10/pago', $payment)->assertSessionHas('error');

        $this->assertSame([], $this->gateway->requests);
        $this->assertSame(0, EventosCompras::query()->count());
        $this->assertSame(1, EventosFuncionesBoletos::query()->count());
    }

    public static function takenSeatStatuses(): array
    {
        return [
            'vendido, tarjeta' => [TicketStatus::Issued, 'card'],
            'vendido, transferencia' => [TicketStatus::Issued, 'transfer'],
            'en otra compra pendiente, tarjeta' => [TicketStatus::Pending, 'card'],
        ];
    }

    public function test_declined_payment_releases_the_seats(): void
    {
        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection());
        $this->post('/compra/10/pago', $this->cardPayment(), ['X-Inertia' => 'true']);

        $purchase = EventosCompras::query()->sole();
        $this->gateway->settle($purchase->pk_openpay, ChargeStatus::Failed);

        $this->get('/compra/confirmacion?id='.$purchase->pk_openpay)
            ->assertRedirect('/compra/10/pago')
            ->assertSessionHas('error');

        $this->assertSame(PurchaseStatus::Rejected, $purchase->fresh()->status());
        $this->assertSame(0, EventosFuncionesBoletos::query()->count());
        Event::assertNotDispatched(WebPurchasePaid::class);
    }

    public function test_charge_for_a_different_amount_does_not_issue_tickets(): void
    {
        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection());

        $this->gateway->amountOverride = 1.0;
        $this->post('/compra/10/pago', $this->cardPayment(), ['X-Inertia' => 'true']);

        $purchase = EventosCompras::query()->sole();
        $this->gateway->settle($purchase->pk_openpay, ChargeStatus::Completed);
        $this->get('/compra/confirmacion?id='.$purchase->pk_openpay);

        $this->assertSame(PurchaseStatus::AwaitingPayment, $purchase->fresh()->status());
        Event::assertNotDispatched(WebPurchasePaid::class);
    }

    public function test_test_customers_are_charged_the_fixed_amount_and_keep_real_totals(): void
    {
        $customer = $this->createCustomer();
        config(['checkout.test_charge.users' => '999, '.$customer->pk_usuario, 'checkout.test_charge.amount' => 1]);

        $this->actingAs($customer, 'customer')->post('/compra/10/seleccion', $this->selection());
        $this->post('/compra/10/pago', $this->cardPayment(), ['X-Inertia' => 'true']);

        $purchase = EventosCompras::query()->sole();
        $this->assertSame(1.0, $this->gateway->requests[0]->amount);
        $this->assertNull($this->gateway->requests[0]->installments);
        $this->assertGreaterThan(1, (float) $purchase->total_compra);

        $this->gateway->settle($purchase->pk_openpay, ChargeStatus::Completed);
        $this->get('/compra/confirmacion?id='.$purchase->pk_openpay)->assertRedirect('/compra/'.$purchase->codigo);

        $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status());
        Event::assertDispatchedTimes(WebPurchasePaid::class, 1);
    }

    public function test_transfer_shows_spei_instructions_and_keeps_tickets_pending(): void
    {
        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection());

        $response = $this->post('/compra/10/pago', ['metodo' => 'transfer', 'acepto' => true]);

        $purchase = EventosCompras::query()->sole();
        $response->assertRedirect('/compra/'.$purchase->codigo);
        $this->assertSame(PurchaseStatus::AwaitingTransfer, $purchase->status());
        $this->assertSame([TicketStatus::Pending->value], $this->ticketStatuses($purchase));

        $this->get('/compra/'.$purchase->codigo)
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.status', 'awaiting_transfer')
                ->where('order.transfer.clabe', '646180111812345678')
                ->missing('order.downloadUrl'));
    }

    public function test_payment_page_shows_the_promotion_only_when_it_gives_free_tickets(): void
    {
        $selection = fn (array $seats) => ['funcion' => 20, 'localidad' => 30, 'seccion' => 'pref', 'asientos' => $seats];

        DB::table('eventos_localidades')->where('pk_evento_localidad', 30)->update(['promocion' => 42]);
        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $selection(['A3', 'A4']))->assertRedirect('/compra/10/pago');

        $this->get('/compra/10/pago')
            ->assertInertia(fn (Assert $page) => $page->component('Checkout/Payment')->where('promotionText', ''));

        DB::table('eventos_localidades')->where('pk_evento_localidad', 30)->update(['promocion' => 1]);
        $this->post('/compra/10/seleccion', $selection(['A3', 'A4']))->assertRedirect('/compra/10/pago');

        $this->get('/compra/10/pago')
            ->assertInertia(fn (Assert $page) => $page->component('Checkout/Payment')->where('promotionText', '2X1'));
    }

    public function test_transfer_is_rejected_when_disabled(): void
    {
        config(['checkout.transfer_enabled' => false]);
        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection());

        $this->post('/compra/10/pago', ['metodo' => 'transfer', 'acepto' => true])->assertSessionHasErrors('metodo');

        $this->assertSame(0, EventosCompras::query()->count());
    }

    public function test_coupon_and_options_are_quoted_on_the_server(): void
    {
        DB::table('eventos')->update(['defender' => 1]);
        DB::table('eventos_codigo_promocion')->insert([
            'pk_evento' => 10, 'codigo_promocion' => 'PROMO10', 'tipo' => 1, 'promocion' => 10,
        ]);

        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection());

        $this->postJson('/compra/10/cotizacion', ['cupon' => 'NOEXISTE'])->assertStatus(422)->assertJsonValidationErrors('cupon');

        $this->postJson('/compra/10/cotizacion', ['cupon' => 'PROMO10', 'defender' => true])
            ->assertOk()
            ->assertJsonPath('quote.discount', 108)
            ->assertJsonPath('quote.defender', 86.4)
            ->assertJsonPath('quote.coupon.code', 'PROMO10')
            ->assertJsonPath('quote.total', 1129.31);
    }

    public function test_purchases_are_private_to_their_owner(): void
    {
        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection());
        $this->post('/compra/10/pago', ['metodo' => 'transfer', 'acepto' => true]);
        $purchase = EventosCompras::query()->sole();

        $other = $this->createCustomer(['correo' => 'otro@gmail.com', 'telefono' => '9937777777']);

        $this->actingAs($other, 'customer')->get('/compra/'.$purchase->codigo)->assertNotFound();
        $this->actingAs($other, 'customer')->get('/compra/'.$purchase->codigo.'/boletos.pdf')->assertNotFound();
    }

    public function test_webhook_requires_credentials_and_confirms_with_the_gateway(): void
    {
        config(['services.openpay.webhook_user' => 'openpay', 'services.openpay.webhook_password' => 'clave']);

        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection());
        $this->post('/compra/10/pago', $this->cardPayment(), ['X-Inertia' => 'true']);
        $purchase = EventosCompras::query()->sole();

        $payload = ['type' => 'charge.succeeded', 'transaction' => ['id' => $purchase->pk_openpay, 'status' => 'completed']];

        $this->postJson('/webhooks/openpay', $payload)->assertUnauthorized();
        $this->postJson('/webhooks/openpay', $payload, ['PHP_AUTH_USER' => 'openpay', 'PHP_AUTH_PW' => 'mal'])->assertUnauthorized();

        // El contenido dice "completed", pero la API aún no: no se emiten boletos.
        $this->postJson('/webhooks/openpay', $payload, $this->webhookAuth())->assertOk();
        $this->assertSame(PurchaseStatus::AwaitingPayment, $purchase->fresh()->status());

        $this->gateway->settle($purchase->pk_openpay, ChargeStatus::Completed);
        $this->postJson('/webhooks/openpay', $payload, $this->webhookAuth())->assertOk();
        $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status());
    }

    public function test_reconcile_command_keeps_unpaid_card_payments(): void
    {
        config(['checkout.card_review_since' => '2000-01-01 00:00:00']);
        $this->actingAs($this->createCustomer(), 'customer')->post('/compra/10/seleccion', $this->selection());
        $this->post('/compra/10/pago', $this->cardPayment(), ['X-Inertia' => 'true']);
        $purchase = EventosCompras::query()->sole();
        $tickets = EventosFuncionesBoletos::query()->count();

        DB::table('eventos_compras')->update(['creacion_fecha' => Carbon::now('America/Mexico_City')->subHours(5)]);

        $this->artisan('checkout:reconcile')->assertSuccessful();
        $this->assertSame(PurchaseStatus::AwaitingPayment, $purchase->fresh()->status());
        $this->assertSame($tickets, EventosFuncionesBoletos::query()->count());
    }

    public function test_whole_tables_are_chosen_as_a_table_and_issued_per_chair(): void
    {
        $this->addTableZone();
        $customer = $this->createCustomer();
        $this->actingAs($customer, 'customer');

        // Las sillas de una mesa completa no se eligen sueltas; las de una mesa por silla sí.
        $this->postJson('/compra/10/asientos', ['funcion' => 20, 'seccion' => 'mesas', 'asiento' => 'M1-1', 'accion' => 'apartar'])->assertStatus(422);
        $this->post('/compra/10/seleccion', $this->tableSelection(['M1-1']))->assertSessionHasErrors('asientos');

        $this->postJson('/compra/10/asientos', ['funcion' => 20, 'seccion' => 'mesas', 'asiento' => 'M1', 'accion' => 'apartar'])
            ->assertOk()
            ->assertJsonPath('status', 'held');
        $this->getJson('/compra/10/funciones/20/secciones/mesas')
            ->assertJsonPath('statuses.M1', 'mio')
            ->assertJsonPath('statuses.M1-3', 'mio');

        $this->post('/compra/10/seleccion', $this->tableSelection(['M1', 'M2-1']))->assertRedirect('/compra/10/pago');
        $this->post('/compra/10/pago', $this->cardPayment(), ['X-Inertia' => 'true'])->assertStatus(409);

        $purchase = EventosCompras::query()->where('pk_evento_compra_tipo', PaymentType::Web->value)->sole();
        $tickets = EventosFuncionesBoletos::query()->where('pk_evento_compra', $purchase->pk_evento_compra)->orderBy('asiento')->get();

        // Como deboletox: la mesa se reparte en un boleto por silla con su parte del precio…
        $this->assertSame(['M1-1', 'M1-2', 'M1-3', 'M1-4', 'M2-1'], $tickets->pluck('asiento')->all());
        $this->assertEquals([400, 400, 400, 400, 1600], $tickets->pluck('precio')->map(fn ($price) => (float) $price)->all());
        // …y queda ocupada con un boleto marcador de cortesía en otra orden.
        $marker = EventosFuncionesBoletos::query()->where('asiento', 'M1')->sole();
        $this->assertNotSame($purchase->pk_evento_compra, $marker->pk_evento_compra);
        $this->assertSame(0.0, (float) $marker->precio);

        $this->actingAs($this->createCustomer(['correo' => 'otra@deboleto.test']), 'customer');
        $this->getJson('/compra/10/funciones/20/secciones/mesas')
            ->assertJsonPath('statuses.M1', 'vendido')
            ->assertJsonPath('statuses.M1-2', 'vendido')
            ->assertJsonPath('statuses.M2-1', 'vendido')
            ->assertJsonMissingPath('statuses.M2-2');
        $this->post('/compra/10/seleccion', $this->tableSelection(['M1']))->assertSessionHas('error');
    }

    public function test_whole_tables_need_their_seats_per_table_setup(): void
    {
        $this->addTableZone(configured: false);

        $this->actingAs($this->createCustomer(), 'customer')
            ->post('/compra/10/seleccion', $this->tableSelection(['M1']))
            ->assertSessionHasErrors(['asientos' => 'La mesa M1 se vende completa, pero su zona aún no tiene configurados los asientos por mesa. Intenta más tarde.']);
    }

    private function tableSelection(array $units): array
    {
        return ['funcion' => 20, 'secciones' => [['localidad' => 32, 'seccion' => 'mesas', 'asientos' => $units]]];
    }

    /**
     * Zona "Mesas" del mapeador: la mesa M1 (4 sillas) se vende completa y la
     * M2 por silla. El precio de la zona es el de la mesa completa.
     */
    private function addTableZone(bool $configured = true): void
    {
        DB::table('eventos_localidades')->insert([
            'pk_evento_localidad' => 32, 'pk_evento' => 10, 'evento_localidad' => 'Mesas',
            'precio' => 1600, 'comision' => 0, 'comisionWeb' => 0,
        ]);

        if ($configured) {
            DB::table('eventos_localidades_asientos')->insert(['pk_evento_localidad' => 32, 'cantidad_asientos' => 4, 'es_numero' => 1]);
        }

        $tables = <<<'XML'
        <section name="Mesas" section_id="mesas" locality_id="32" color="#7c3aed">
            <rows>
                <row y="30" fila="M1" table="M1" labels="false"><seat seat_id="M1-1" x="10"/><seat seat_id="M1-2" x="11"/></row>
                <row y="32" fila="M1" table="M1" labels="false"><seat seat_id="M1-3" x="10"/><seat seat_id="M1-4" x="11"/></row>
                <row y="30" fila="M2" table="M2" labels="false"><seat seat_id="M2-1" x="20"/><seat seat_id="M2-2" x="21"/></row>
            </rows>
            <tables>
                <table table_id="M1" shape="round" x="10" y="31" chairs="4" sale="table" />
                <table table_id="M2" shape="rect" x="20" y="31" chairs="2" sale="seat" />
            </tables>
        </section>
    </sections>
XML;

        DB::table('view_eventos')->update(['escenario_xml' => str_replace('</sections>', $tables, $this->stageXml())]);
    }

    private function selection(): array
    {
        return ['funcion' => 20, 'localidad' => 30, 'seccion' => 'pref', 'asientos' => ['A1', 'A2']];
    }

    private function multiZoneSelection(): array
    {
        return ['funcion' => 20, 'secciones' => [
            ['localidad' => 30, 'seccion' => 'pref', 'asientos' => ['A1', 'A2']],
            ['localidad' => 31, 'seccion' => 'gen', 'cantidad' => 2],
        ]];
    }

    private function addGeneralZone(int $capacity = 50): void
    {
        DB::table('eventos_localidades')->insert([
            'pk_evento_localidad' => 31, 'pk_evento' => 10, 'evento_localidad' => 'General',
            'precio' => 200, 'comision' => 10, 'comisionWeb' => 20,
        ]);

        $general = <<<XML
        <section name="General" section_id="gen" locality_id="31" color="#3b82f6" capacity="{$capacity}">
            <area color="#3b82f6" name="General">
                <vertex x="0" y="200"/><vertex x="100" y="200"/><vertex x="100" y="300"/>
            </area>
        </section>
    </sections>
XML;

        DB::table('view_eventos')->update(['escenario_xml' => str_replace('</sections>', $general, $this->stageXml())]);
    }

    private function cardPayment(): array
    {
        return ['metodo' => 'card', 'token_id' => 'tok123', 'device_session_id' => 'dev-1', 'acepto' => true];
    }

    private function webhookAuth(): array
    {
        return ['PHP_AUTH_USER' => 'openpay', 'PHP_AUTH_PW' => 'clave'];
    }

    /**
     * @return list<int>
     */
    private function ticketStatuses(EventosCompras $purchase): array
    {
        return EventosFuncionesBoletos::query()->where('pk_evento_compra', $purchase->pk_evento_compra)
            ->pluck('pk_evento_funcion_boleto_status')->map(fn ($status) => (int) $status)->unique()->values()->all();
    }
}
