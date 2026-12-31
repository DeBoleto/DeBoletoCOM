<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Queries\EventReportQuery;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

/**
 * El reporte de participantes solo lleva boletos emitidos (estatus 2): los
 * pendientes de pago (estatus 4) no son participantes.
 */
class RaceParticipantsStatusTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();
        $this->createRaceRegistrationTables();
        Schema::table('evento_boleto_carrera', function (Blueprint $table) {
            foreach (['num_participante', 'fecha_nacimiento', 'talla', 'tipo_sangre', 'tipo_extra', 'tipo_extrab', 'genero', 'discapacidad', 'nombre_emergencia', 'telefono_emergencia'] as $column) {
                $table->string($column)->nullable();
            }
        });
    }

    public function test_only_issued_tickets_are_listed(): void
    {
        $paid = $this->purchase('PAID', PurchaseStatus::Paid);
        $waiting = $this->purchase('WAIT', PurchaseStatus::AwaitingPayment);

        $issuedRegistered = $this->ticket($paid, TicketStatus::Issued, 'Ana');
        $issuedPending = $this->ticket($paid, TicketStatus::Issued);
        $this->ticket($waiting, TicketStatus::Pending, 'Luis');
        $this->ticket($waiting, TicketStatus::Pending);

        $data = app(EventReportQuery::class)->raceParticipants(10, null, null);

        $this->assertSame([$issuedRegistered], $data['registered']->pluck('pk_evento_funcion_boleto')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([$issuedPending], $data['pending']->pluck('pk_evento_funcion_boleto')->map(fn ($id) => (int) $id)->all());
    }

    private function purchase(string $code, PurchaseStatus $status): int
    {
        return DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => 1, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => PaymentType::Web->value,
            'codigo' => $code, 'estatus' => $status->value, 'total_compra' => 500, 'creacion_fecha' => '2026-12-05 07:00:00',
        ]);
    }

    private function ticket(int $purchaseId, TicketStatus $status, ?string $runner = null): int
    {
        static $seat = 0;
        $seat++;

        $id = DB::table('eventos_funciones_boletos')->insertGetId([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $purchaseId,
            'pk_evento_funcion_boleto_status' => $status->value, 'asiento' => "A{$seat}", 'precio' => 500,
        ]);

        if ($runner !== null) {
            DB::table('evento_boleto_carrera')->insert(['pk_evento_compra' => $purchaseId, 'pk_evento_funcion_boleto' => $id, 'nombre' => $runner]);
        }

        return $id;
    }
}
