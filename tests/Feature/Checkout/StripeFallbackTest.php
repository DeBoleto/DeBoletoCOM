<?php

namespace Tests\Feature\Checkout;

use App\Modules\Checkout\Events\WebPurchasePaid;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\ChargeStatus;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakePaymentGateway;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class StripeFallbackTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private const SESSIONS = 'https://api.stripe.com/v1/checkout/sessions';

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();

        Schema::create('evento_boleto_carrera', function (Blueprint $table) {
            $table->increments('pk_evento_boleto_carrera');
            $table->integer('pk_evento_compra')->nullable();
        });

        config([
            'services.stripe.secret' => 'sk_test_123',
            'services.stripe.webhook_secret' => 'whsec_123',
            'checkout.stripe_after_failures' => 2,
        ]);

        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);

        Event::fake([WebPurchasePaid::class]);
    }

    public function test_stripe_is_offered_after_two_openpay_failures(): void
    {
        $this->startPurchase();

        $this->assertStripeOffered(false);

        $this->declinedCardPayment();
        $this->assertStripeOffered(false);

        $this->declinedCardPayment();
        $this->assertStripeOffered(true);
    }

    public function test_stripe_cannot_be_used_before_two_failures(): void
    {
        $this->startPurchase();
        Http::fake();

        $this->post('/compra/10/pago', $this->stripePayment())
            ->assertSessionHas('error', 'El pago con Stripe no está disponible para esta compra.');

        Http::assertNothingSent();
        $this->assertSame(0, EventosCompras::query()->count());
    }

    public function test_stripe_is_not_offered_without_keys(): void
    {
        config(['services.stripe.secret' => null]);
        $this->startPurchase();

        $this->declinedCardPayment();
        $this->declinedCardPayment();

        $this->assertStripeOffered(false);
    }

    public function test_a_card_rejected_while_tokenizing_counts_as_a_failure(): void
    {
        $this->startPurchase();

        $this->postJson('/compra/10/tarjeta-rechazada')->assertOk()->assertJsonPath('stripeAvailable', false);
        $this->postJson('/compra/10/tarjeta-rechazada')->assertOk()->assertJsonPath('stripeAvailable', true);
    }

    public function test_paying_with_stripe_redirects_to_checkout_and_issues_tickets(): void
    {
        $this->startPurchase();
        $this->declinedCardPayment();
        $this->declinedCardPayment();

        Http::fake([self::SESSIONS => Http::response($this->stripeSession('open'))]);

        $this->post('/compra/10/pago', $this->stripePayment() + ['meses' => 3], ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/pay/cs_test_abc');

        $purchase = EventosCompras::query()->where('pk_stripe', 'cs_test_abc')->sole();
        $this->assertSame(PurchaseStatus::AwaitingPayment, $purchase->status());

        Http::assertSent(fn (Request $request) => $request->url() === self::SESSIONS
            && $request->hasHeader('Authorization', 'Bearer sk_test_123')
            && $request['client_reference_id'] === $purchase->codigo
            && $request['line_items'][0]['price_data']['currency'] === 'mxn'
            && $request['line_items'][0]['price_data']['unit_amount'] === 113011
            && str_contains($request['success_url'], '/compra/stripe/regreso?session_id={CHECKOUT_SESSION_ID}'));

        Http::fake([self::SESSIONS.'/cs_test_abc*' => Http::response($this->stripeSession('complete', 'paid', $purchase->codigo))]);

        $this->get('/compra/stripe/regreso?session_id=cs_test_abc')->assertRedirect('/compra/'.$purchase->codigo);

        $purchase->refresh();
        $this->assertSame(PurchaseStatus::Paid, $purchase->status());
        $this->assertSame('XXXXXXXXXXXX4242', $purchase->getAttribute('tarjeta_numero'));
        $this->assertSame(['A1', 'A2'], EventosFuncionesBoletos::query()->where('pk_evento_funcion_boleto_status', TicketStatus::Issued->value)->orderBy('asiento')->pluck('asiento')->all());
        Event::assertDispatchedTimes(WebPurchasePaid::class, 1);
    }

    public function test_cancelling_on_stripe_releases_the_purchase(): void
    {
        $this->startPurchase();
        $this->declinedCardPayment();
        $this->declinedCardPayment();

        Http::fake([
            self::SESSIONS => Http::response($this->stripeSession('open')),
            self::SESSIONS.'/cs_test_abc/expire' => Http::response($this->stripeSession('expired')),
            self::SESSIONS.'/cs_test_abc*' => Http::response($this->stripeSession('open')),
        ]);

        $this->post('/compra/10/pago', $this->stripePayment(), ['X-Inertia' => 'true'])->assertStatus(409);

        $this->get('/compra/10/pago?stripe=cancelado')
            ->assertInertia(fn (Assert $page) => $page->where('notice', 'No se completó el pago con Stripe. Puedes intentarlo de nuevo.'));

        $purchase = EventosCompras::query()->where('pk_stripe', 'cs_test_abc')->sole();
        $this->assertSame(PurchaseStatus::Rejected, $purchase->status());
        $this->assertSame(0, EventosFuncionesBoletos::query()->where('pk_evento_compra', $purchase->pk_evento_compra)->count());
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/cs_test_abc/expire'));
    }

    public function test_the_webhook_needs_a_valid_signature_and_confirms_with_stripe(): void
    {
        $purchase = $this->stripePurchase();
        $payload = ['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_test_abc']]];

        $this->postJson('/webhooks/stripe', $payload, ['Stripe-Signature' => 't='.time().',v1=falsa'])->assertUnauthorized();

        Http::fake([self::SESSIONS.'/cs_test_abc*' => Http::response($this->stripeSession('complete', 'paid', $purchase->codigo))]);

        $this->webhook($payload)->assertOk()->assertJsonPath('status', 'ok');

        $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status());
    }

    public function test_an_expired_session_releases_the_tickets(): void
    {
        $purchase = $this->stripePurchase();
        Http::fake([self::SESSIONS.'/cs_test_abc*' => Http::response($this->stripeSession('expired'))]);

        $this->webhook(['type' => 'checkout.session.expired', 'data' => ['object' => ['id' => 'cs_test_abc']]])->assertOk();

        $this->assertSame(PurchaseStatus::Rejected, $purchase->fresh()->status());
        $this->assertSame(0, EventosFuncionesBoletos::query()->where('pk_evento_compra', $purchase->pk_evento_compra)->count());
    }

    private function startPurchase(): void
    {
        $this->actingAs($this->createCustomer(), 'customer')
            ->post('/compra/10/seleccion', ['funcion' => 20, 'localidad' => 30, 'seccion' => 'pref', 'asientos' => ['A1', 'A2']])
            ->assertRedirect('/compra/10/pago');
    }

    private function declinedCardPayment(): void
    {
        $this->gateway->nextStatus = ChargeStatus::Failed;

        $this->post('/compra/10/pago', ['metodo' => 'card', 'token_id' => 'tok123', 'device_session_id' => 'dev-1', 'acepto' => true])
            ->assertSessionHas('error');
    }

    private function assertStripeOffered(bool $offered): void
    {
        $this->get('/compra/10/pago')->assertInertia(fn (Assert $page) => $page->where('stripeAvailable', $offered));
    }

    private function stripePurchase(): EventosCompras
    {
        $this->startPurchase();
        $this->declinedCardPayment();
        $this->declinedCardPayment();

        Http::fake([self::SESSIONS => Http::response($this->stripeSession('open'))]);
        $this->post('/compra/10/pago', $this->stripePayment(), ['X-Inertia' => 'true'])->assertStatus(409);

        return EventosCompras::query()->where('pk_stripe', 'cs_test_abc')->sole();
    }

    private function stripePayment(): array
    {
        return ['metodo' => 'stripe', 'acepto' => true];
    }

    private function stripeSession(string $status, string $paymentStatus = 'unpaid', ?string $code = null): array
    {
        $code ??= (string) EventosCompras::query()->latest('pk_evento_compra')->value('codigo');

        return [
            'id' => 'cs_test_abc',
            'status' => $status,
            'payment_status' => $paymentStatus,
            'amount_total' => 113011,
            'client_reference_id' => $code,
            'url' => $status === 'open' ? 'https://checkout.stripe.com/c/pay/cs_test_abc' : null,
            'payment_intent' => $paymentStatus === 'paid' ? ['latest_charge' => [
                'billing_details' => ['name' => 'ANA LOPEZ'],
                'payment_method_details' => ['card' => ['last4' => '4242', 'exp_month' => 4, 'exp_year' => 2030, 'brand' => 'visa']],
            ]] : null,
        ];
    }

    private function webhook(array $payload): TestResponse
    {
        $body = json_encode($payload);
        $timestamp = time();

        return $this->call('POST', '/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", 'whsec_123'),
        ], $body);
    }
}
