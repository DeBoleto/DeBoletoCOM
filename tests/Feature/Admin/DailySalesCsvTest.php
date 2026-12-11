<?php

namespace Tests\Feature\Admin;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class DailySalesCsvTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['boxoffice.enforce_menu_privileges' => false]);
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();

        foreach (['evento_compra_tipo' => fn (Blueprint $t) => $t->string('evento_compra_tipo')->nullable()] as $column => $add) {
            if (! Schema::hasColumn('eventos_compras_tipos', $column)) {
                Schema::table('eventos_compras_tipos', $add);
            }
        }
        if (! Schema::hasColumn('eventos_compras', 'comentario')) {
            Schema::table('eventos_compras', fn (Blueprint $t) => $t->string('comentario')->nullable());
        }
        DB::table('eventos_compras_tipos')->where('pk_evento_compra_tipo', 1)->update(['evento_compra_tipo' => 'Efectivo']);
        DB::table('eventos_compras_tipos')->where('pk_evento_compra_tipo', 2)->update(['evento_compra_tipo' => 'Tarjeta']);
    }

    public function test_the_csv_has_the_deboletox_columns_for_one_day_or_a_range(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx', 'nombre' => 'Ana', 'apellido_paterno' => 'López', 'apellido_materno' => 'Ruiz']);

        $this->ticket(1, 1, 'A1', 1500, 0, '2026-12-01 10:00:00', $admin->pk_usuario, comentario: 'Pago exacto');
        $this->ticket(2, 2, 'A2', 500, 0, '2026-12-01 23:59:00', $admin->pk_usuario, comisionServicio: 15);
        $this->ticket(3, 1, 'A3', 0, 1, '2026-12-01 12:00:00', $admin->pk_usuario);
        $this->ticket(4, 1, 'A4', 500, 0, '2026-12-02 09:00:00', $admin->pk_usuario);
        $this->ticket(5, 8, 'A5', 500, 0, '2026-12-01 13:00:00', $admin->pk_usuario);

        $csv = $this->download($admin, '/dashboard/eventos/boletos-por-fecha?desde=2026-12-01');
        $lines = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));

        $this->assertSame(['Folio', 'Evento', 'Zona', 'Asiento', 'Precio', 'Comision', 'Comision Tarjeta', 'Total_Compra', 'Folio_Compra', 'Fecha_Compra', 'Usuario', 'Correo_Usuario', 'Compra_tipo', 'Tipo_Boleto', 'Comentario'], $lines[0]);
        $this->assertCount(5, $lines);
        $this->assertSame(['Concierto de prueba', 'Preferente', 'A1', '1500', '20', '', '1,520.00', '1', '2026-12-01 10:00:00', 'Ana López Ruiz', 'admin@deboleto.mx', 'Efectivo', 'Venta', 'Pago exacto'], array_slice($lines[1], 1));
        $this->assertSame(['20', '15', '535', 'Tarjeta'], [$lines[2][5], $lines[2][6], $lines[2][7], $lines[2][12]]);
        $this->assertSame(['0', '0', 'Cortesia'], [$lines[3][5], $lines[3][7], $lines[3][13]]);
        $this->assertSame(['', 'Venta web (Stripe)'], [$lines[4][6], $lines[4][12]]);

        $range = $this->download($admin, '/dashboard/eventos-excel/ticket?datea=01-12-2026&dateb=02-12-2026');
        $this->assertCount(6, array_filter(explode("\n", trim($range))));
    }

    public function test_invalid_ranges_are_rejected(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);

        $this->actingAs($admin, 'admin')->withSession(['backoffice.menu.admin' => []])
            ->get('/dashboard/eventos/boletos-por-fecha?desde=2026-12-02&hasta=2026-12-01')
            ->assertSessionHasErrors('hasta');
    }

    private function download($admin, string $url): string
    {
        $response = $this->actingAs($admin, 'admin')->withSession(['backoffice.menu.admin' => []])->get($url)->assertOk();
        $this->assertStringContainsString('BOLETOS_POR_DIA.csv', $response->headers->get('content-disposition'));

        $content = file_get_contents($response->baseResponse->getFile()->getPathname());
        $this->assertStringStartsWith("\u{FEFF}", $content);

        return substr($content, 3);
    }

    private function ticket(int $purchase, int $type, string $seat, float $price, int $courtesy, string $date, int $user, ?string $comentario = null, float $comisionServicio = 0): void
    {
        DB::table('eventos_compras')->insert(['pk_evento_compra' => $purchase, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => $type, 'comentario' => $comentario]);
        DB::table('eventos_funciones_boletos')->insert([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $purchase,
            'pk_evento_funcion_boleto_status' => 2, 'asiento' => $seat, 'precio' => $price, 'cortesia' => $courtesy,
            'comision_servicio' => $comisionServicio, 'creacion_fecha' => $date, 'creacion_pk_usuario' => $user,
        ]);
    }
}
