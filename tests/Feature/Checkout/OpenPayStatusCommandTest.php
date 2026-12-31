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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\FakePaymentGateway;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class OpenPayStatusCommandTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([WebPurchasePaid::class]);
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();
    }

    public function test_only_reads_the_status_and_does_not_change_the_purchase(): void
    {
        $id = $this->purchase('WEB1', 'tr1abcdef', ChargeStatus::Completed);

        $this->artisan('openpay:status', ['compra' => (string) $id])
            ->expectsOutputToContain('Estatus en DeBoleto: AwaitingPayment (5)')
            ->expectsOutputToContain('Estatus en OpenPay: completed')
            ->expectsOutputToContain('--confirmar')
            ->assertSuccessful();

        $this->assertSame(PurchaseStatus::AwaitingPayment->value, $this->statusOf($id));
        Event::assertNotDispatched(WebPurchasePaid::class);
    }

    public function test_finds_the_purchase_by_code_or_by_openpay_id(): void
    {
        $this->purchase('WEB2', 'tr2abcdef', ChargeStatus::Failed, 'tarjeta rechazada');

        $this->artisan('openpay:status', ['compra' => 'WEB2'])
            ->expectsOutputToContain('Estatus en OpenPay: failed')
            ->expectsOutputToContain('tarjeta rechazada')
            ->assertSuccessful();

        $this->artisan('openpay:status', ['compra' => 'tr2abcdef'])
            ->expectsOutputToContain('Código: WEB2')
            ->assertSuccessful();
    }

    public function test_confirmar_marks_a_charged_purchase_as_paid(): void
    {
        $id = $this->purchase('WEB3', 'tr3abcdef', ChargeStatus::Completed);

        $this->artisan('openpay:status', ['compra' => (string) $id, '--confirmar' => true])
            ->expectsOutputToContain('La compra quedó pagada')
            ->assertSuccessful();

        $this->assertSame(PurchaseStatus::Paid->value, $this->statusOf($id));
    }

    public function test_confirmar_does_nothing_if_openpay_did_not_charge(): void
    {
        $id = $this->purchase('WEB4', 'tr4abcdef', ChargeStatus::InProgress);

        $this->artisan('openpay:status', ['compra' => (string) $id, '--confirmar' => true])
            ->expectsOutputToContain('No se cambió la compra')
            ->assertSuccessful();

        $this->assertSame(PurchaseStatus::AwaitingPayment->value, $this->statusOf($id));
    }

    public function test_unknown_purchase_or_without_openpay_charge_fails(): void
    {
        $this->artisan('openpay:status', ['compra' => 'NOEXISTE'])
            ->expectsOutputToContain('No encontré la compra')
            ->assertFailed();

        $id = $this->purchase('WEB5', null, ChargeStatus::Completed);

        $this->artisan('openpay:status', ['compra' => (string) $id])
            ->expectsOutputToContain('no tiene cargo de OpenPay')
            ->assertFailed();
    }

    private function statusOf(int $id): int
    {
        return (int) DB::table('eventos_compras')->where('pk_evento_compra', $id)->value('estatus');
    }

    private function purchase(string $code, ?string $chargeId, ChargeStatus $status, ?string $error = null): int
    {
        $id = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => 1, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => PaymentType::Web->value,
            'codigo' => $code, 'pk_openpay' => $chargeId, 'estatus' => PurchaseStatus::AwaitingPayment->value,
            'total_compra' => 500, 'creacion_fecha' => '2026-12-05 07:00:00',
        ]);
        DB::table('eventos_funciones_boletos')->insert([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $id,
            'pk_evento_funcion_boleto_status' => TicketStatus::Pending->value, 'asiento' => "A{$id}", 'precio' => 500,
        ]);

        if ($chargeId !== null) {
            DB::table('eventos_compras_logs')->insert([
                'pk_usuario' => 1, 'pk_openpay' => $chargeId,
                'json_compra' => json_encode(['source' => PendingPurchaseWriter::SOURCE, 'purchase_code' => $code, 'amount' => 520, 'owner' => 'sesion']),
            ]);
            $this->gateway->charges[$chargeId] = new Charge($chargeId, $status, 520.0, $code, 'card', errorMessage: $error);
        }

        return $id;
    }
}
