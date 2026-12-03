<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Exports\RaceParticipantsExport;
use App\Modules\Events\Models\Views\EventoFuncionVista;
use App\Modules\Events\Models\Views\EventoVista;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTemplatesTest extends TestCase
{
    private function base(): array
    {
        return [
            'title' => 'Reporte',
            'event' => tap(new EventoVista)->setRawAttributes(['pk_evento' => 1, 'evento' => 'Prueba', 'escenario' => 'Foro', 'direccion' => 'Centro', 'ciudad' => 'Villahermosa', 'estado' => 'Tabasco']),
            'period' => 'Domingo 08 de Noviembre de 2026',
            'generatedAt' => Carbon::now(),
            'pendingColumns' => true,
        ];
    }

    private function function(): EventoFuncionVista
    {
        return tap(new EventoFuncionVista)->setRawAttributes(['pk_evento_funcion' => 1, 'fecha_natural' => '08/11/2026', 'hora_natural' => '20:00']);
    }

    private function render(string $view, array $data): string
    {
        return Pdf::loadView("boxoffice.pdf.reports.{$view}", $this->base() + $data)->output();
    }

    public function test_all_report_pdfs_render(): void
    {
        $line = ['locality' => 'ORO', 'price' => 500.0, 'capacity' => 100, 'sold' => 10, 'courtesies' => 2, 'blocked' => 1, 'used' => 13, 'toSell' => 3, 'toCollect' => 1500.0, 'available' => 87, 'saleAmount' => 5000.0, 'pendingAmount' => 43500.0, 'total' => 16, 'percentage' => 13.0];
        $totals = array_map(fn ($value) => is_numeric($value) ? $value : 0, $line);
        $paymentRow = ['type' => 'Efectivo', 'locality' => 'ORO', 'quantity' => 2, 'unit_price' => 500.0, 'amount' => 1000.0, 'service' => 60.0, 'card' => 30.0, 'commissions' => 90.0, 'total' => 1090.0, 'defender' => 85.0];
        $payment = ['title' => 'Tabla Venta en Taquilla (Terminal Bancaria)', 'web' => false, 'show_card' => true, 'card_label' => 'Comisión Terminal', 'rows' => [$paymentRow], 'totals' => array_diff_key($paymentRow, ['type' => 0, 'locality' => 0, 'unit_price' => 0])];
        $detailed = [
            'function' => $this->function(),
            'sales' => [['label' => 'Taquilla - Efectivo', 'tickets' => 2, 'amount' => 1000.0], ['label' => 'Website - Por recibir pago', 'tickets' => 0, 'amount' => 0.0]],
            'general' => ['rows' => [['locality' => 'ORO', 'quantity' => 2, 'courtesies' => 1, 'blocked' => 0, 'unit_price' => 500.0, 'service' => 60.0, 'online' => 10.0, 'amount' => 1000.0, 'commissions' => 70.0, 'total' => 1070.0]], 'totals' => ['quantity' => 2, 'courtesies' => 1, 'service' => 60.0, 'online' => 10.0, 'amount' => 1000.0, 'commissions' => 70.0, 'total' => 1070.0]],
            'payments' => ['Terminal' => $payment, 'Web' => ['rows' => [], 'web' => true] + $payment],
            'commissionSummary' => ['service' => 60.0, 'card' => 30.0, 'online' => 10.0],
            'defender' => 85.0,
        ];
        $parkingRow = ['locality' => 'ORO', 'total' => 4, 'price' => 50.0, 'commission' => 5.0, 'amount' => 200.0, 'commissions' => 20.0, 'grandTotal' => 220.0];
        $eventTotals = ['tickets' => 100, 'sold' => 10, 'available' => 90];

        $outputs = [
            $this->render('general', ['functions' => [['function' => $this->function(), 'lines' => [$line], 'sold' => 10, 'courtesies' => 2, 'reserved' => 1, 'people' => 13, 'hasCapacity' => true, 'totals' => $totals]]]),
            $this->render('general-defender', ['functions' => [['function' => $this->function(), 'lines' => [['locality' => 'ORO', 'price' => 500.0, 'capacity' => 100, 'sold' => 3, 'saleAmount' => 1500.0, 'defender' => 120.0]], 'sold' => 3, 'people' => 3, 'totals' => ['capacity' => 100, 'sold' => 3, 'saleAmount' => 1500.0, 'defender' => 120.0]]]]),
            $this->render('detailed', ['functions' => [$detailed]]),
            $this->render('detailed', ['functions' => [$detailed], 'hideCardCommission' => true]),
            $this->render('detailed', ['functions' => [$detailed], 'defenderReport' => true]),
            $this->render('payments', ['rows' => [['date' => '01/11/2026', 'description' => 'Anticipo', 'reason' => 'Orden de pago', 'comments' => '', 'amount' => 5000.0]], 'total' => 5000.0]),
            $this->render('whatsapp', ['functions' => [['function' => $this->function(), 'rows' => [['locality' => 'ORO', 'purchases' => 3, 'tickets' => 5, 'cost' => 45.0]], 'totals' => ['purchases' => 3, 'tickets' => 5, 'cost' => 45.0]]], 'eventTotals' => $eventTotals]),
            $this->render('parking', ['rows' => [$parkingRow], 'total' => 4, 'totals' => ['total' => 4, 'amount' => 200.0, 'commissions' => 20.0, 'grandTotal' => 220.0], 'functions' => [['function' => $this->function(), 'sold' => 4, 'people' => 4]], 'eventTotals' => $eventTotals]),
            $this->render('daily', [
                'sections' => [
                    ['title' => 'Efectivo', 'rows' => [['purchase' => 9, 'time' => '10:30', 'seat' => null, 'locality' => 'ORO', 'tickets' => 2, 'amount' => 1000.0, 'commission' => 60.0, 'total' => 1060.0]], 'totals' => ['tickets' => 2, 'amount' => 1000.0, 'commission' => 60.0, 'total' => 1060.0]],
                    ['title' => 'En línea', 'rows' => [], 'totals' => ['tickets' => 0, 'amount' => 0, 'commission' => 0, 'total' => 0]],
                ],
                'localities' => [['locality' => 'ORO', 'tickets' => 2, 'amount' => 1000.0, 'commission' => 60.0, 'total' => 1060.0]],
                'totals' => ['tickets' => 2, 'amount' => 1000.0, 'commission' => 60.0, 'total' => 1060.0],
                'periodLabel' => 'Fecha de corte',
            ]),
        ];

        foreach ($outputs as $output) {
            $this->assertStringStartsWith('%PDF', $output);
        }
    }

    public function test_race_export_uses_event_catalogs(): void
    {
        $participant = (object) [
            'pk_evento_funcion_boleto' => 55, 'pk_evento_localidad' => 99, 'evento_localidad' => '10K', 'num_participante' => 12,
            'nombre' => 'Ana', 'correo' => 'a@b.mx', 'telefono' => '9931234567', 'creacion_fecha' => '2026-11-01 10:00:00',
            'fecha_nacimiento' => '1990-01-01', 'talla' => 2, 'tipo_sangre' => 4, 'tipo_extra' => 1, 'tipo_extrab' => 'ACME',
            'genero' => 2, 'discapacidad' => 'No', 'nombre_emergencia' => 'Luis', 'telefono_emergencia' => '9937654321',
        ];
        $pending = collect([(object) ['pk_evento_funcion_boleto' => 56, 'evento_localidad' => '10K']]);

        $default = (new RaceParticipantsExport(1, collect([$participant]), $pending))->array();
        $this->assertSame('Mediana', $default[0]['Talla']);
        $this->assertSame('O+', $default[0]['Tipo de sangre']);
        $this->assertSame('Femenino', $default[0]['Género']);
        $this->assertSame(56, $default[1]['Folio']);
        $this->assertSame('', $default[1]['Nombre']);

        $custom = (new RaceParticipantsExport(1157, collect([$participant]), collect()))->array();
        $this->assertSame('MEDIANA', $custom[0]['Talla']);
        $this->assertSame('Corte dama', $custom[0]['Corte Playera']);
        $this->assertSame('ACME', $custom[0]['EMPRESA/INSTITUCIÓN']);

        $doubles = new RaceParticipantsExport(1086, collect([$participant]), collect());
        $this->assertSame('B DOBLES', $doubles->array()[0]['SubCategoria']);
        $this->assertContains('Nombre de pareja', $doubles->headings());
    }
}
