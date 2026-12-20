<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Queries\SalesBreakdownQuery;
use App\Modules\BoxOffice\Services\Reports\EventReportBuilder;
use App\Modules\Checkout\Events\TicketsTransferred;
use App\Modules\Checkout\Events\TicketTransferOffered;
use App\Modules\Checkout\Services\TicketTransfers;
use App\Modules\Dashboard\Exports\RowsExport;
use App\Modules\Dashboard\Services\DailySalesCsv;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

/**
 * Un traspaso no cambia los totales de reportes, cortes ni exportaciones: el
 * boleto nuevo ocupa el lugar del transferido y el dinero sigue en la compra
 * de origen.
 */
class TransferredTicketsReportTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private const CASHIER = 99;

    private Usuarios $owner;

    private Usuarios $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00', 'America/Mexico_City'));
        config(['checkout.transfer.whatsapp' => true]);
        config(['boxoffice.enforce_menu_privileges' => false]);
        Event::fake([TicketTransferOffered::class, TicketsTransferred::class]);
        $this->createLegacyCheckoutTables();
        $this->createTransferTables();
        $this->createRefundTables();
        $this->seedSeatMapEvent(locality: ['capacidad' => 50]);
        if (! Schema::hasColumn('eventos_compras_tipos', 'evento_compra_tipo')) {
            Schema::table('eventos_compras_tipos', fn (Blueprint $t) => $t->string('evento_compra_tipo')->nullable());
        }
        foreach (['comentario', 'entrega_medio'] as $column) {
            if (! Schema::hasColumn('eventos_compras', $column)) {
                Schema::table('eventos_compras', fn (Blueprint $t) => $t->string($column)->nullable());
            }
        }
        DB::table('eventos_funciones')->insert(['pk_evento_funcion' => 20, 'pk_evento' => 10, 'fecha' => '2026-12-12 20:00:00']);
        Schema::create('eventos_totales', function (Blueprint $table) {
            $table->integer('pk_evento')->primary();
            $table->integer('total_boletos')->default(0);
            $table->integer('total_boletos_vendidos')->default(0);
        });
        DB::table('eventos_totales')->insert(['pk_evento' => 10, 'total_boletos' => 50, 'total_boletos_vendidos' => 4]);
        $this->owner = $this->createCustomer(['nombre' => 'Ana', 'correo' => 'ana@gmail.com', 'telefono' => '9931234567']);
        $this->admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx', 'telefono' => '9930000001']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_reports_and_exports_give_the_same_totals_after_a_transfer(): void
    {
        $web = $this->purchase(1, PaymentType::Web, (int) $this->owner->pk_usuario,
            ['total_compra' => 1000, 'total_comision_aplicacion' => 80, 'total_comision_pago_linea' => 30, 'total_defender' => 20],
            [[500, 0], [500, 0], [0, 1]]);
        $cash = $this->purchase(2, PaymentType::Cash, self::CASHIER, ['total_compra' => 500, 'total_comision_aplicacion' => 40], [[500, 0]]);

        $before = $this->snapshot();

        $webTickets = $this->ticketIds(1);
        $this->transfer($web, [$webTickets[1], $webTickets[2]], '9931112233');
        $this->transfer($cash, $this->ticketIds(2), 'luis@gmail.com');

        $this->assertSame(3, DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto_status', TicketStatus::Transferred->value)->count());
        $this->assertEquals($before, $this->snapshot());

        $transferred = DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto_status', TicketStatus::Transferred->value)->pluck('pk_evento_funcion_boleto')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([], array_values(array_intersect($transferred, array_column($this->exportRows(), 'Folio'))));
        $csvFolios = array_map(fn (array $row) => (int) $row[DailySalesCsv::COLUMNS[0]], app(DailySalesCsv::class)->rows(Carbon::parse('2026-11-01'), Carbon::parse('2026-12-31')));
        $this->assertSame([], array_values(array_intersect($transferred, $csvFolios)));
    }

    private function snapshot(): array
    {
        $event = EventoVista::query()->findOrFail(10);
        $builder = app(EventReportBuilder::class);
        $sales = app(SalesBreakdownQuery::class);
        $from = Carbon::parse('2026-11-01');
        $to = Carbon::parse('2026-12-31');
        $rows = $this->exportRows();
        $sum = fn (string $column) => round(array_sum(array_column($rows, $column)), 2);
        $plain = fn ($collection) => json_decode(json_encode($collection), true);

        return [
            'general' => $builder->general($event),
            'detailed' => $builder->detailed($event),
            'general_defender' => $builder->general($event, true),
            'detailed_defender' => $builder->detailed($event, true),
            'web_cut' => $plain($sales->byPaymentType(10, PaymentType::Web, null, $from, $to, true)),
            'web_sales' => $plain($sales->byPaymentType(10, PaymentType::Web, null, null, null, false)),
            'cashier_cut' => $plain($sales->byPaymentType(10, PaymentType::Cash, self::CASHIER, $from, $to, true)),
            'all_cut' => $plain($sales->byPaymentType(10, PaymentType::Cash, null, $from, $to, true)),
            'sold' => $plain($sales->sold(10, null, null, null)),
            'courtesies' => $plain($sales->courtesies(10, null, null)),
            'export' => [count($rows), $sum('Precio'), $sum('Comisión'), $sum('Total')],
            'daily_csv' => $this->dailyCsv('2026-11-01', '2026-12-31'),
            'daily_csv_today' => $this->dailyCsv('2026-12-10', '2026-12-10'),
        ];
    }

    private function dailyCsv(string $from, string $to): array
    {
        $rows = app(DailySalesCsv::class)->rows(Carbon::parse($from), Carbon::parse($to));

        return [count($rows), array_sum(array_map(fn (array $row) => (float) str_replace(',', '', $row[DailySalesCsv::COLUMNS[7]]), $rows))];
    }

    private function exportRows(): array
    {
        Excel::fake();
        $this->actingAs($this->admin, 'admin')->withSession(['backoffice.menu.admin' => []])
            ->get(route('admin.tickets.export', 10))->assertOk();

        $rows = [];
        Excel::assertDownloaded('boletos-10.xlsx', function (RowsExport $export) use (&$rows) {
            $headings = $export->headings();
            $rows = array_map(fn ($row) => array_combine($headings, $row), $export->array());

            return true;
        });

        return $rows;
    }

    private function transfer(EventosCompras $purchase, array $tickets, string $to): void
    {
        $email = str_contains($to, '@') ? $to : null;
        $phone = $email === null ? $to : null;
        $transfers = app(TicketTransfers::class);
        ['transfer' => $transfer] = $transfers->start($purchase, $this->owner, $tickets, $email, $phone);
        $recipient = Usuarios::query()->where($email ? 'correo' : 'telefono', $to)->first()
            ?? $this->createCustomer(['correo' => $email ?? "{$to}@gmail.com", 'telefono' => $phone ?? '99'.substr(md5($to), 0, 8)]);
        $transfers->accept($transfer, $recipient, null, null);
    }

    private function purchase(int $id, PaymentType $type, int $seller, array $attributes, array $tickets): EventosCompras
    {
        DB::table('eventos_compras')->insert($attributes + [
            'pk_evento_compra' => $id, 'pk_usuario' => $this->owner->pk_usuario, 'pk_evento' => 10, 'pk_evento_funcion' => 20,
            'pk_evento_compra_tipo' => $type->value, 'estatus' => 0, 'codigo' => "compra-{$id}", 'creacion_fecha' => '2026-12-01 10:00:00',
        ]);

        foreach ($tickets as $index => [$price, $courtesy]) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $id,
                'pk_evento_funcion_boleto_status' => TicketStatus::Issued->value, 'asiento' => "C{$id}-{$index}",
                'precio' => $price, 'cortesia' => $courtesy, 'comision_deboleto' => $courtesy ? 0 : 40, 'codigo' => md5("{$id}-{$index}"),
                'adquisicion_pk_usuario' => $seller, 'adquisicion_fecha' => '2026-12-01 10:00:00', 'creacion_fecha' => '2026-12-01 10:00:00',
            ]);
        }

        return EventosCompras::query()->findOrFail($id);
    }

    private function ticketIds(int $purchaseId): array
    {
        return DB::table('eventos_funciones_boletos')->where('pk_evento_compra', $purchaseId)->orderBy('pk_evento_funcion_boleto')
            ->pluck('pk_evento_funcion_boleto')->map(fn ($id) => (int) $id)->all();
    }
}
