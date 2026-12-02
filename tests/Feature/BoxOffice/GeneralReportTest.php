<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Services\Reports\EventReportBuilder;
use App\Modules\Events\Models\Views\EventoVista;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class GeneralReportTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    public function test_promotional_prices_fill_their_own_capacity_without_negative_availability(): void
    {
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent(locality: ['capacidad' => 100]);
        DB::table('eventos_compras')->insert(['pk_evento_compra' => 1, 'pk_evento' => 10, 'pk_evento_compra_tipo' => 1]);

        $tickets = [[500, 0, 10], [500, 1, 2], [350, 0, 6], [400, 0, 3]];
        foreach ($tickets as [$price, $courtesy, $count]) {
            for ($i = 0; $i < $count; $i++) {
                DB::table('eventos_funciones_boletos')->insert([
                    'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => 1,
                    'pk_evento_funcion_boleto_status' => 2, 'asiento' => "A{$price}{$courtesy}{$i}", 'precio' => $price, 'cortesia' => $courtesy,
                ]);
            }
        }

        $report = app(EventReportBuilder::class)->general(EventoVista::query()->findOrFail(10))[0];
        $lines = collect($report['lines'])->keyBy('price');

        $this->assertSame(91, $lines[500.0]['capacity']);
        $this->assertSame(79, $lines[500.0]['available']);
        $this->assertSame([6, 6, 0], [$lines[350.0]['capacity'], $lines[350.0]['sold'], $lines[350.0]['available']]);
        $this->assertSame([3, 3, 0], [$lines[400.0]['capacity'], $lines[400.0]['sold'], $lines[400.0]['available']]);
        $this->assertSame(100, $report['totals']['capacity']);
        $this->assertSame(79, $report['totals']['available']);
        $this->assertSame(39500.0, $lines[500.0]['pendingAmount']);
        $this->assertSame(0.0, $lines[350.0]['pendingAmount']);
        $this->assertSame(39500.0, $report['totals']['pendingAmount']);
    }
}
