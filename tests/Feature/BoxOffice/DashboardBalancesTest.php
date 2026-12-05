<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Queries\DashboardQuery;
use App\Modules\BoxOffice\Services\Reports\EventReportBuilder;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class DashboardBalancesTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    public function test_sold_amount_follows_the_general_report_rules(): void
    {
        $this->createLegacyCheckoutTables();
        Schema::create('gastos', function (Blueprint $table) {
            $table->id();
            $table->integer('id_evento');
            $table->decimal('monto', 14, 2);
        });
        $this->seedSeatMapEvent(locality: ['capacidad' => 100]);
        DB::table('view_eventos_funciones')->insert(['pk_evento_funcion' => 21, 'pk_evento' => 10, 'fecha' => '2026-12-13 20:00:00', 'cerrado' => 1]);
        DB::table('eventos_compras')->insert(['pk_evento_compra' => 1, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 1]);
        DB::table('gastos')->insert(['id_evento' => 10, 'monto' => 300]);

        $this->tickets(20, TicketStatus::Issued, 500, 3);
        $this->tickets(20, TicketStatus::Issued, 350, 2);
        $this->tickets(20, TicketStatus::Issued, 200, 2, courtesy: 1);
        $this->tickets(20, TicketStatus::Pending, 500, 4);
        $this->tickets(20, TicketStatus::Blocked, 500, 1, courtesy: 1);
        $this->tickets(20, TicketStatus::Replaced, 500, 2);
        $this->tickets(20, TicketStatus::ChargedBack, 500, 1);
        $this->tickets(20, TicketStatus::Issued, 500, 2, hidden: 1);
        $this->tickets(21, TicketStatus::Issued, 500, 5);

        $balances = app(DashboardQuery::class)->balances([10]);
        $report = app(EventReportBuilder::class)->general(EventoVista::query()->findOrFail(10));

        $this->assertSame(['sold' => 2200.0, 'paid' => 300.0, 'available' => 1900.0], $balances[10]);
        $this->assertSame((float) $report[0]['totals']['saleAmount'], $balances[10]['sold']);
    }

    private function tickets(int $function, TicketStatus $status, float $price, int $count, int $courtesy = 0, int $hidden = 0): void
    {
        static $seat = 0;

        for ($i = 0; $i < $count; $i++) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento' => 10, 'pk_evento_funcion' => $function, 'pk_evento_localidad' => 30, 'pk_evento_compra' => 1,
                'pk_evento_funcion_boleto_status' => $status->value, 'asiento' => 'S'.(++$seat), 'precio' => $price,
                'cortesia' => $courtesy, 'ocultar' => $hidden,
            ]);
        }
    }
}
