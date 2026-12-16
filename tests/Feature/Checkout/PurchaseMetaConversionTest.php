<?php

namespace Tests\Feature\Checkout;

use App\Modules\Checkout\Jobs\SendConversionEvent;
use App\Modules\Checkout\Services\PaymentProcessor;
use App\Modules\Checkout\Services\PendingPurchaseWriter;
use App\Modules\Checkout\Tracking\MetaPixels;
use App\Modules\Checkout\Tracking\MetaTracker;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\Charge;
use App\Modules\Payments\Data\ChargeStatus;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakePaymentGateway;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

/**
 * Purchase de Meta al validarse el pago (como en deboletox): API de conversiones
 * con los píxeles que tienen token y el píxel del navegador en la página de la
 * compra, con el mismo event_id para que Meta no lo cuente doble.
 */
class PurchaseMetaConversionTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private const SELECTION = ['funcion' => 20, 'localidad' => 30, 'seccion' => 'pref', 'asientos' => ['A1', 'A2']];

    private const CARD = ['metodo' => 'card', 'token_id' => 'tok123', 'device_session_id' => 'dev-1', 'acepto' => true];

    private FakePaymentGateway $gateway;

    private Usuarios $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Bus::fake([SendConversionEvent::class]);
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
        $this->app->instance(MetaPixels::class, new class extends MetaPixels
        {
            public function forEvent(int $eventId): array
            {
                return ['browser' => ['111111111'], 'server' => ['111111111']];
            }
        });
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();
        $this->customer = $this->createCustomer();
    }

    public function test_confirmed_payment_sends_purchase_to_the_conversions_api(): void
    {
        app(MetaTracker::class)->rememberContext($this->customer->pk_usuario, 10);
        $purchase = $this->purchase('11111111-1111-4111-8111-111111111111', ChargeStatus::Completed);

        app(PaymentProcessor::class)->sync($purchase);

        $this->assertSame(PurchaseStatus::Paid->value, (int) $purchase->fresh()->estatus);
        Bus::assertDispatchedTimes(SendConversionEvent::class, 1);
        Bus::assertDispatched(SendConversionEvent::class, function (SendConversionEvent $job) {
            return $job->eventId === 10
                && $job->name === 'Purchase'
                && $job->metaEventId === 'purchase-11111111-1111-4111-8111-111111111111'
                && $job->customData['currency'] === 'MXN'
                && $job->customData['value'] === 540.0
                && $job->customData['order_id'] === '11111111-1111-4111-8111-111111111111'
                && $job->userData['em'] === hash('sha256', 'ana@gmail.com')
                && $job->userData['external_id'] === hash('sha256', (string) $this->customer->pk_usuario)
                && isset($job->userData['client_ip_address'], $job->userData['client_user_agent']);
        });
    }

    public function test_the_purchase_page_fires_the_same_purchase_in_the_browser(): void
    {
        $purchase = $this->purchase('22222222-2222-4222-8222-222222222222', ChargeStatus::Completed);
        app(PaymentProcessor::class)->sync($purchase);

        $this->actingAs($this->customer, 'customer')->get(route('checkout.complete', '22222222-2222-4222-8222-222222222222'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metaPixel.0.name', 'Purchase')
                ->where('metaPixel.0.eventId', 'purchase-22222222-2222-4222-8222-222222222222')
                ->where('metaPixel.0.pixels', ['111111111'])
                ->where('metaPixel.0.data.value', 540)
                ->where('metaPixel.0.data.currency', 'MXN'));

        // El navegador no vuelve a mandarlo a la API: ya salió al confirmarse el pago.
        Bus::assertDispatchedTimes(SendConversionEvent::class, 1);
    }

    public function test_unpaid_purchases_do_not_send_purchase(): void
    {
        $purchase = $this->purchase('33333333-3333-4333-8333-333333333333', ChargeStatus::InProgress);

        app(PaymentProcessor::class)->sync($purchase);

        Bus::assertNotDispatched(SendConversionEvent::class);
        $this->actingAs($this->customer, 'customer')->get(route('checkout.complete', '33333333-3333-4333-8333-333333333333'))
            ->assertInertia(fn (Assert $page) => $page->where('metaPixel', []));
    }

    public function test_test_charges_are_not_reported_to_meta(): void
    {
        $purchase = $this->purchase('44444444-4444-4444-8444-444444444444', ChargeStatus::Completed, testCharge: true);

        app(PaymentProcessor::class)->sync($purchase);

        Bus::assertNotDispatched(SendConversionEvent::class);
    }

    public function test_approved_card_sends_purchase_before_showing_the_summary(): void
    {
        $this->gateway->nextStatus = ChargeStatus::Completed;
        $this->actingAs($this->customer, 'customer')->post('/compra/10/seleccion', self::SELECTION);

        $response = $this->post('/compra/10/pago', self::CARD);

        $purchase = EventosCompras::query()->sole();
        $response->assertRedirect('/compra/'.$purchase->codigo);
        // Antes de cargar el resumen ya está en la cola de la API de conversiones.
        $this->assertSame(['purchase-'.$purchase->codigo], $this->serverPurchases());

        $this->assertSummaryFiresPurchase($purchase);
        $this->assertSame(['purchase-'.$purchase->codigo], $this->serverPurchases());
    }

    public function test_3d_secure_sends_purchase_before_showing_the_summary(): void
    {
        $this->actingAs($this->customer, 'customer')->post('/compra/10/seleccion', self::SELECTION);
        $this->post('/compra/10/pago', self::CARD, ['X-Inertia' => 'true'])->assertStatus(409);
        $purchase = EventosCompras::query()->sole();
        $this->assertSame([], $this->serverPurchases());

        $this->gateway->settle($purchase->pk_openpay, ChargeStatus::Completed);
        $this->get('/compra/confirmacion?id='.$purchase->pk_openpay)->assertRedirect('/compra/'.$purchase->codigo);
        $this->assertSame(['purchase-'.$purchase->codigo], $this->serverPurchases());

        $this->assertSummaryFiresPurchase($purchase);
    }

    /**
     * @return list<string> event_id de los Purchase encolados para la API de conversiones.
     */
    private function serverPurchases(): array
    {
        return Bus::dispatched(SendConversionEvent::class, fn (SendConversionEvent $job) => $job->name === 'Purchase')
            ->map(fn (SendConversionEvent $job) => $job->metaEventId)
            ->values()
            ->all();
    }

    private function assertSummaryFiresPurchase(EventosCompras $purchase): void
    {
        $this->get('/compra/'.$purchase->codigo)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Checkout/Complete')
                ->where('metaPixel', fn ($events) => collect($events)
                    ->where('name', 'Purchase')
                    ->pluck('eventId')
                    ->all() === ['purchase-'.$purchase->codigo]));
    }

    private function purchase(string $code, ChargeStatus $status, bool $testCharge = false): EventosCompras
    {
        $chargeId = 'tr'.substr($code, 0, 8);
        $purchaseId = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => $this->customer->pk_usuario, 'pk_evento' => 10, 'pk_evento_funcion' => 20,
            'pk_evento_compra_tipo' => PaymentType::Web->value, 'codigo' => $code, 'pk_openpay' => $chargeId,
            'estatus' => PurchaseStatus::AwaitingPayment->value, 'total_compra' => 500, 'total_comision_aplicacion' => 40,
            'creacion_fecha' => now()->toDateTimeString(),
        ]);
        DB::table('eventos_funciones_boletos')->insert([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $purchaseId,
            'pk_evento_funcion_boleto_status' => TicketStatus::Pending->value, 'asiento' => "A{$purchaseId}", 'precio' => 500,
        ]);
        DB::table('eventos_compras_logs')->insert([
            'pk_usuario' => $this->customer->pk_usuario, 'pk_openpay' => $chargeId,
            'json_compra' => json_encode(['source' => PendingPurchaseWriter::SOURCE, 'purchase_code' => $code, 'amount' => 560, 'test_charge' => $testCharge]),
        ]);
        $this->gateway->charges[$chargeId] = new Charge($chargeId, $status, 560.0, $code, 'card');

        return EventosCompras::query()->findOrFail($purchaseId);
    }
}
