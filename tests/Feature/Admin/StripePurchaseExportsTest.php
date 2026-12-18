<?php

namespace Tests\Feature\Admin;

use App\Modules\Dashboard\Exports\RowsExport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class StripePurchaseExportsTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['boxoffice.enforce_menu_privileges' => false]);
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();

        if (! Schema::hasColumn('eventos_compras_tipos', 'evento_compra_tipo')) {
            Schema::table('eventos_compras_tipos', fn (Blueprint $t) => $t->string('evento_compra_tipo')->nullable());
        }
        foreach (['comentario', 'entrega_medio'] as $column) {
            if (! Schema::hasColumn('eventos_compras', $column)) {
                Schema::table('eventos_compras', fn (Blueprint $t) => $t->string($column)->nullable());
            }
        }
        if (! Schema::hasTable('eventos_funciones')) {
            Schema::create('eventos_funciones', function (Blueprint $t) {
                $t->integer('pk_evento_funcion')->primary();
                $t->dateTime('fecha')->nullable();
            });
        }
        DB::table('eventos_funciones')->insert(['pk_evento_funcion' => 20, 'fecha' => '2026-12-20 20:00:00']);
        DB::table('eventos_compras_tipos')->where('pk_evento_compra_tipo', 3)->update(['evento_compra_tipo' => 'Web']);
        DB::table('eventos_compras_tipos')->where('pk_evento_compra_tipo', 8)->update(['evento_compra_tipo' => 'Web']);
    }

    public function test_the_excel_files_mark_the_purchases_paid_with_stripe(): void
    {
        Excel::fake();
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);

        foreach ([1 => 3, 2 => 8] as $purchaseId => $type) {
            DB::table('eventos_compras')->insert(['pk_evento_compra' => $purchaseId, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => $type, 'estatus' => 0, 'pk_usuario' => $admin->pk_usuario, 'total_envio' => 15]);
            DB::table('eventos_funciones_boletos')->insert(['pk_evento_compra' => $purchaseId, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_funcion_boleto_status' => 2, 'asiento' => "A{$purchaseId}", 'precio' => 500, 'adquisicion_pk_usuario' => $admin->pk_usuario]);
        }

        $this->actingAs($admin, 'admin')->withSession(['backoffice.menu.admin' => []])
            ->get('/dashboard/eventos/10/boletos/excel')->assertOk();

        Excel::assertDownloaded('boletos-10.xlsx', function (RowsExport $export) {
            $payment = array_search('Forma de pago', $export->headings(), true);
            $whatsapp = array_search('Comisión WhatsApp', $export->headings(), true);
            $rows = $export->array();

            return array_column($rows, $payment) === ['Web', 'Venta web (Stripe)']
                && $rows[0][$whatsapp] > 0 && $rows[1][$whatsapp] === $rows[0][$whatsapp];
        });
    }

    public function test_only_purchases_that_paid_whatsapp_delivery_get_its_fee(): void
    {
        Excel::fake();
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);

        foreach ([1 => [15, ['A1', 'A2']], 2 => [0, ['A3']], 3 => [null, ['A4']]] as $purchaseId => [$delivery, $seats]) {
            DB::table('eventos_compras')->insert(['pk_evento_compra' => $purchaseId, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 3, 'estatus' => 0, 'pk_usuario' => $admin->pk_usuario, 'total_envio' => $delivery]);
            foreach ($seats as $seat) {
                DB::table('eventos_funciones_boletos')->insert(['pk_evento_compra' => $purchaseId, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_funcion_boleto_status' => 2, 'asiento' => $seat, 'precio' => 500, 'adquisicion_pk_usuario' => $admin->pk_usuario]);
            }
        }

        $this->actingAs($admin, 'admin')->withSession(['backoffice.menu.admin' => []])
            ->get('/dashboard/eventos/10/boletos/excel')->assertOk();

        Excel::assertDownloaded('boletos-10.xlsx', function (RowsExport $export) {
            $whatsapp = array_search('Comisión WhatsApp', $export->headings(), true);

            return array_column($export->array(), $whatsapp) === [7.5, 7.5, 0, 0];
        });
    }

    public function test_stripe_purchases_show_the_service_commission_like_web(): void
    {
        Excel::fake();
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);

        foreach ([1 => 3, 2 => 8] as $purchaseId => $type) {
            DB::table('eventos_compras')->insert(['pk_evento_compra' => $purchaseId, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => $type, 'estatus' => 0, 'pk_usuario' => $admin->pk_usuario]);
            DB::table('eventos_funciones_boletos')->insert(['pk_evento_compra' => $purchaseId, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_funcion_boleto_status' => 2, 'asiento' => "A{$purchaseId}", 'precio' => 500, 'comision_deboleto' => 40, 'comision_servicio' => 25, 'adquisicion_pk_usuario' => $admin->pk_usuario]);
        }

        foreach ([false, true] as $stored) {
            config(['boxoffice.rules.stored_commission_since_event' => $stored ? 1 : 999999]);
            $this->actingAs($admin, 'admin')->withSession(['backoffice.menu.admin' => []])
                ->get('/dashboard/eventos/10/boletos/excel')->assertOk();

            Excel::assertDownloaded('boletos-10.xlsx', function (RowsExport $export) use ($stored) {
                $commission = array_search('Comisión', $export->headings(), true);
                $total = array_search('Total', $export->headings(), true);
                $rows = $export->array();

                return $rows[0][$commission] === ($stored ? 40.0 : 20.0)
                    && $rows[1][$commission] === $rows[0][$commission]
                    && $rows[1][$total] === $rows[0][$total];
            });
        }
    }
}
