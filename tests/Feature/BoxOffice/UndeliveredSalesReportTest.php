<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Queries\SalesBreakdownQuery;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class UndeliveredSalesReportTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private const CASHIER = 99;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();

        $this->purchase(1, PaymentType::Cash, PurchaseStatus::Paid, TicketStatus::Pending, 2);
        $this->purchase(2, PaymentType::Cash, PurchaseStatus::Paid, TicketStatus::Issued, 1);
        $this->purchase(3, PaymentType::Cash, PurchaseStatus::Cancelled, TicketStatus::Pending, 1);
        $this->purchase(4, PaymentType::Web, PurchaseStatus::AwaitingPayment, TicketStatus::Pending, 1);
        $this->purchase(5, PaymentType::Web, PurchaseStatus::Paid, TicketStatus::Issued, 1);
    }

    public function test_sales_report_counts_paid_box_office_sales_whose_tickets_were_not_delivered(): void
    {
        $query = app(SalesBreakdownQuery::class);
        $day = Carbon::parse('2026-12-21');

        $cash = $query->byPaymentType(10, PaymentType::Cash, self::CASHIER, $day, $day, false, undelivered: true);
        $this->assertSame(3, (int) $cash->sum('total_vendidos'));
        $this->assertSame(2, (int) $cash->sum('total_compras'));

        $web = $query->byPaymentType(10, PaymentType::Web, null, $day, $day, false, undelivered: true);
        $this->assertSame(1, (int) $web->sum('total_vendidos'));

        $this->assertSame(4, (int) $query->sold(10, self::CASHIER, $day, $day, undelivered: true)->sum('total_boletos_vendidos'));
    }

    public function test_other_reports_still_count_only_delivered_tickets(): void
    {
        $query = app(SalesBreakdownQuery::class);

        $this->assertSame(1, (int) $query->byPaymentType(10, PaymentType::Cash, null, null, null, false)->sum('total_vendidos'));
        $this->assertSame(2, (int) $query->sold(10, null, null, null)->sum('total_boletos_vendidos'));
    }

    private function purchase(int $id, PaymentType $type, PurchaseStatus $status, TicketStatus $ticketStatus, int $tickets): void
    {
        DB::table('eventos_compras')->insert([
            'pk_evento_compra' => $id, 'pk_usuario' => 1, 'pk_evento' => 10, 'pk_evento_funcion' => 20,
            'pk_evento_compra_tipo' => $type->value, 'estatus' => $status->value, 'codigo' => "compra-{$id}",
            'total_compra' => 500 * $tickets,
        ]);

        for ($index = 0; $index < $tickets; $index++) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $id,
                'pk_evento_funcion_boleto_status' => $ticketStatus->value, 'asiento' => "C{$id}-{$index}", 'precio' => 500,
                'comision_deboleto' => 20, 'codigo' => md5("{$id}-{$index}"), 'adquisicion_pk_usuario' => self::CASHIER,
                'adquisicion_fecha' => '2026-12-21 18:30:00',
            ]);
        }
    }
}
