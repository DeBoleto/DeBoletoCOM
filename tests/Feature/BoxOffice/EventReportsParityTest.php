<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Services\Reports\EventReportBuilder;
use App\Modules\Events\Models\Views\EventoVista;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

/**
 * Los reportes muestran los mismos datos que deboletox.
 */
class EventReportsParityTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private int $seat = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent(locality: ['capacidad' => 50]);
        Schema::create('eventos_totales', function (Blueprint $table) {
            $table->integer('pk_evento')->primary();
            $table->integer('total_boletos')->default(0);
            $table->integer('total_boletos_vendidos')->default(0);
        });
        DB::table('eventos_totales')->insert(['pk_evento' => 10, 'total_boletos' => 50, 'total_boletos_vendidos' => 7]);
        DB::table('eventos_compras_tipos')->insert(['pk_evento_compra_tipo' => 6, 'comision_porcentaje' => 0]);
    }

    public function test_general_shows_used_tickets_percentage_and_people(): void
    {
        $this->purchase(1, 1, ['total_comision_aplicacion' => 40], [[500, 0, 2, 4], [500, 1, 2, 2], [500, 1, 3, 3]]);

        $report = $this->builder()->general($this->event())[0];
        $line = $report['lines'][0];

        $this->assertSame([4, 2, 3, 9], [$line['sold'], $line['courtesies'], $line['blocked'], $line['used']]);
        $this->assertSame(41, $line['available']);
        $this->assertSame(18.0, $line['percentage']);
        $this->assertSame(9, $report['people']);
        $this->assertSame(9, $report['totals']['used']);
    }

    public function test_detailed_has_sales_by_type_and_commission_breakdown(): void
    {
        $this->purchase(1, 1, ['total_comision_aplicacion' => 40], [[500, 0, 2, 2], [500, 0, 2, 2]]);
        $this->purchase(2, 2, ['total_comision_aplicacion' => 20, 'total_comision_tarjeta' => 15], [[500, 0, 2, 1]]);
        $this->purchase(3, 3, ['total_comision_pago_linea' => 25], [[500, 0, 2, 3]]);
        $this->purchase(4, 3, ['estatus' => 4, 'total_compra' => 1000, 'total_comision_pago_linea' => 99], [[500, 0, 4, 2]]);
        $this->purchase(5, 8, ['total_comision_pago_linea' => 10], [[500, 0, 2, 1]]);

        $report = $this->builder()->detailed($this->event())[0];
        $sales = collect($report['sales'])->keyBy('label');

        $this->assertSame(['tickets' => 4, 'amount' => 2000.0], array_intersect_key($sales['Taquilla - Efectivo'], ['tickets' => 0, 'amount' => 0]));
        $this->assertSame(1, $sales['Taquilla - Tarjeta']['tickets']);
        $this->assertSame(0, $sales['Taquilla - Transferencia']['tickets']);
        $this->assertSame(['tickets' => 4, 'amount' => 2000.0], array_intersect_key($sales['Website - Pago en línea'], ['tickets' => 0, 'amount' => 0]));
        $this->assertSame(4, $report['payments']['Web']['totals']['quantity']);
        $this->assertSame(['tickets' => 2, 'amount' => 1000.0], array_intersect_key($sales['Website - Por recibir pago'], ['tickets' => 0, 'amount' => 0]));

        $this->assertSame(['service' => 60.0, 'card' => 15.0, 'online' => 35.0], $report['commissionSummary']);
        $this->assertSame('Tabla Venta en Taquilla (Efectivo)', $report['payments']['Cash']['title']);
        $this->assertSame('Efectivo', $report['payments']['Cash']['rows'][0]['type']);

    }

    public function test_defender_reports_use_only_purchases_with_defender(): void
    {
        $this->purchase(1, 3, ['total_defender' => 80], [[500, 0, 2, 2]]);
        $this->purchase(2, 3, ['total_defender' => 0], [[500, 0, 2, 3]]);

        $general = $this->builder()->generalDefender($this->event())[0];
        $this->assertSame(2, $general['sold']);
        $this->assertSame(['capacity' => 50, 'sold' => 2, 'saleAmount' => 1000.0, 'defender' => 80.0], array_intersect_key($general['lines'][0], array_flip(['capacity', 'sold', 'saleAmount', 'defender'])));

        $detailed = $this->builder()->detailed($this->event(), defenderOnly: true)[0];
        $this->assertSame(['Web'], array_keys($detailed['payments']));
        $this->assertSame(2, $detailed['payments']['Web']['totals']['quantity']);
        $web = $detailed['payments']['Web']['totals'];
        $this->assertEqualsWithDelta(($web['amount'] + $web['service']) * 0.08, $detailed['defender'], 0.001);
    }

    public function test_parking_daily_and_event_totals(): void
    {
        DB::table('eventos')->update(['estacionamiento_precio' => 50, 'estacionamiento_comision' => 5]);
        $this->purchase(1, 1, ['creacion_fecha' => '2026-12-01 10:00:00'], [[500, 0, 2, 2]]);
        $this->purchase(2, 8, ['creacion_fecha' => '2026-12-01 11:00:00'], [[500, 0, 2, 1]]);
        DB::table('eventos_estacionamiento_boleto')->insert(['pk_evento' => 10, 'pk_evento_compra' => 1, 'lugar' => 'E1', 'precio' => 50]);

        $parking = $this->builder()->parking($this->event());
        $this->assertSame(['total' => 1, 'amount' => 50.0, 'commissions' => 5.0, 'grandTotal' => 55.0], $parking['totals']);
        $this->assertSame(['tickets' => 50, 'sold' => 7, 'available' => 43], $parking['eventTotals']);

        $daily = $this->builder()->daily($this->event(), Carbon::parse('2026-12-01'));
        $this->assertSame(['Efectivo', 'Terminal bancaria', 'En línea', 'Canje', 'Transferencia'], array_column($daily['sections'], 'title'));
        $this->assertSame(1500.0 + $daily['totals']['commission'], $daily['totals']['total']);
        $this->assertSame(1, $daily['sections'][2]['totals']['tickets']);
    }

    private function purchase(int $id, int $type, array $attributes, array $tickets): void
    {
        DB::table('eventos_compras')->insert($attributes + [
            'pk_evento_compra' => $id, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => $type, 'estatus' => 0,
        ]);

        foreach ($tickets as [$price, $courtesy, $status, $count]) {
            for ($i = 0; $i < $count; $i++) {
                DB::table('eventos_funciones_boletos')->insert([
                    'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $id,
                    'pk_evento_funcion_boleto_status' => $courtesy && $status === 3 ? 3 : $status,
                    'asiento' => 'A'.(++$this->seat), 'precio' => $courtesy ? 0 : $price, 'cortesia' => $courtesy,
                ]);
            }
        }
    }

    private function builder(): EventReportBuilder
    {
        return app(EventReportBuilder::class);
    }

    private function event(): EventoVista
    {
        return EventoVista::query()->findOrFail(10);
    }
}
