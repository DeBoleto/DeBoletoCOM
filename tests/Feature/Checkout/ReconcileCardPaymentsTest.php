<?php

namespace Tests\Feature\Checkout;

use App\Modules\Checkout\Events\WebPurchasePaid;
use App\Modules\Checkout\Services\PendingPurchaseWriter;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\Charge;
use App\Modules\Payments\Data\ChargeStatus;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\FakePaymentGateway;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class ReconcileCardPaymentsTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.redis.offline' => ['host' => '127.0.0.1', 'port' => 1, 'timeout' => 0.1],
            'checkout.holds_redis_connection' => 'offline',
            'checkout.card_review_hours' => 4,
            'checkout.card_review_since' => '2026-12-01 00:00:00',
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-05 12:00:00', 'America/Mexico_City'));
        Event::fake([WebPurchasePaid::class]);

        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_only_paid_card_purchases_change_and_unpaid_ones_are_kept(): void
    {
        $paid = $this->purchase('2026-12-05 07:00:00', ChargeStatus::Completed);
        $abandoned = $this->purchase('2026-12-05 06:00:00', ChargeStatus::InProgress);
        $failed = $this->purchase('2026-12-04 10:00:00', ChargeStatus::Failed);
        $recent = $this->purchase('2026-12-05 10:30:00', ChargeStatus::Completed);
        $beforeCutoff = $this->purchase('2026-11-30 22:00:00', ChargeStatus::Completed);

        $this->artisan('checkout:reconcile')
            ->expectsOutput('Compras con tarjeta por revisar: 3')
            ->expectsOutput('Compras con tarjeta marcadas como pagadas: 1')
            ->expectsOutput('Compras con tarjeta que se quedaron igual: 2')
            ->expectsOutput('Compras con tarjeta que no se pudieron consultar: 0')
            ->expectsOutput('Compras con tarjeta que aún no cumplen 4 horas: 1')
            ->assertSuccessful();

        $this->assertStatus($paid, PurchaseStatus::Paid, TicketStatus::Issued);
        $this->assertStatus($abandoned, PurchaseStatus::AwaitingPayment, TicketStatus::Pending);
        $this->assertStatus($failed, PurchaseStatus::AwaitingPayment, TicketStatus::Pending);
        $this->assertStatus($recent, PurchaseStatus::AwaitingPayment, TicketStatus::Pending);
        $this->assertStatus($beforeCutoff, PurchaseStatus::AwaitingPayment, TicketStatus::Pending);
        Event::assertDispatchedTimes(WebPurchasePaid::class, 1);

        Carbon::setTestNow(Carbon::parse('2026-12-05 15:00:00', 'America/Mexico_City'));

        $this->artisan('checkout:reconcile')
            ->expectsOutput('Compras con tarjeta por revisar: 3')
            ->expectsOutput('Compras con tarjeta marcadas como pagadas: 1')
            ->expectsOutput('Compras con tarjeta que se quedaron igual: 2')
            ->expectsOutput('Compras con tarjeta que aún no cumplen 4 horas: 0')
            ->assertSuccessful();

        $this->assertStatus($recent, PurchaseStatus::Paid, TicketStatus::Issued);
    }

    private function assertStatus(int $purchaseId, PurchaseStatus $purchase, TicketStatus $tickets): void
    {
        $this->assertSame($purchase->value, (int) DB::table('eventos_compras')->where('pk_evento_compra', $purchaseId)->value('estatus'));
        $this->assertSame([$tickets->value], DB::table('eventos_funciones_boletos')->where('pk_evento_compra', $purchaseId)->pluck('pk_evento_funcion_boleto_status')->map(fn ($status) => (int) $status)->all());
    }

    private function purchase(string $createdAt, ChargeStatus $chargeStatus): int
    {
        static $number = 0;
        $number++;
        $code = "WEB{$number}";
        $chargeId = "tr{$number}abcdef";

        $purchaseId = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => 1, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => PaymentType::Web->value,
            'codigo' => $code, 'pk_openpay' => $chargeId, 'estatus' => PurchaseStatus::AwaitingPayment->value,
            'total_compra' => 500, 'creacion_fecha' => $createdAt,
        ]);
        DB::table('eventos_funciones_boletos')->insert([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $purchaseId,
            'pk_evento_funcion_boleto_status' => TicketStatus::Pending->value, 'asiento' => "A{$number}", 'precio' => 500,
        ]);
        DB::table('eventos_compras_logs')->insert([
            'pk_usuario' => 1, 'pk_openpay' => $chargeId,
            'json_compra' => json_encode(['source' => PendingPurchaseWriter::SOURCE, 'purchase_code' => $code, 'amount' => 520, 'owner' => 'sesion']),
        ]);

        $this->gateway->charges[$chargeId] = new Charge($chargeId, $chargeStatus, 520.0, $code, 'card');

        return $purchaseId;
    }
}
