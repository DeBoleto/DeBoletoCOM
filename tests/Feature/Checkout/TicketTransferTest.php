<?php

namespace Tests\Feature\Checkout;

use App\Modules\BoxOffice\Queries\EventReportQuery;
use App\Modules\Checkout\Events\TicketsTransferred;
use App\Modules\Checkout\Events\TicketTransferOffered;
use App\Modules\Checkout\Exceptions\TransferException;
use App\Modules\Checkout\Models\BoletoTraspaso;
use App\Modules\Checkout\Services\TicketTransfers;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class TicketTransferTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $owner;

    private Usuarios $luis;

    private EventosCompras $purchase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00', 'America/Mexico_City'));
        config(['checkout.transfer.whatsapp' => true]);
        Event::fake([TicketTransferOffered::class, TicketsTransferred::class]);
        $this->createLegacyCheckoutTables();
        $this->createTransferTables();
        $this->seedSeatMapEvent();
        $this->owner = $this->createCustomer(['correo' => 'ana@gmail.com', 'telefono' => '9931234567']);
        $this->luis = $this->createCustomer(['correo' => 'luis@gmail.com', 'telefono' => '9931112233']);
        $this->purchase = $this->paidPurchase(['A1', 'A2']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_accepting_creates_a_new_purchase_with_new_tickets_and_marks_originals_transferred(): void
    {
        $a1 = $this->ticket('A1');
        $transfer = $this->start([$a1->pk_evento_funcion_boleto], phone: '9931112233')['transfer'];

        $new = $this->transfers()->accept($transfer, $this->luis, '201.1.1.1', 'Prueba');

        $this->assertNotSame($this->purchase->pk_evento_compra, $new->pk_evento_compra);
        $this->assertSame(PurchaseStatus::Paid, $new->status());
        $this->assertSame(PaymentType::Web->value, (int) $new->pk_evento_compra_tipo);
        $this->assertEquals(0, (float) $new->total_compra);

        $copy = DB::table('eventos_funciones_boletos')->where('pk_evento_compra', $new->pk_evento_compra)->sole();
        $this->assertSame(TicketStatus::Issued->value, (int) $copy->pk_evento_funcion_boleto_status);
        $this->assertSame('A1', $copy->asiento);
        $this->assertEquals([500.0, 40.0, 20.0], [(float) $copy->precio, (float) $copy->comision_deboleto, (float) $copy->comision_servicio]);
        $this->assertSame('2026-12-01 10:00:00', (string) $copy->adquisicion_fecha);
        $this->assertNotSame($a1->codigo, $copy->codigo);
        $this->assertNotEquals($a1->pk_evento_funcion_boleto, $copy->pk_evento_funcion_boleto);
        $this->assertSame((int) $new->pk_usuario, (int) $copy->adquisicion_pk_usuario);

        $this->assertSame(TicketStatus::Transferred->value, (int) $a1->fresh()->pk_evento_funcion_boleto_status);
        $this->assertSame(PurchaseStatus::Paid, $this->purchase->fresh()->status());
        $this->assertDatabaseHas('boletos_traspasos_detalle', [
            'pk_boleto_traspaso' => $transfer->pk_boleto_traspaso,
            'pk_evento_funcion_boleto_origen' => $a1->pk_evento_funcion_boleto,
            'pk_evento_funcion_boleto_destino' => $copy->pk_evento_funcion_boleto,
        ]);
        $this->assertDatabaseHas('boletos_traspasos', [
            'pk_boleto_traspaso' => $transfer->pk_boleto_traspaso,
            'estatus' => BoletoTraspaso::STATUS_ACCEPTED,
            'pk_evento_compra_destino' => $new->pk_evento_compra,
            'aceptado_ip' => '201.1.1.1',
        ]);
    }

    public function test_transferring_every_ticket_marks_the_purchase_transferred(): void
    {
        $transfer = $this->start($this->ticketIds(), email: 'luis@gmail.com')['transfer'];

        $this->transfers()->accept($transfer, $this->luis, null, null);

        $this->assertSame(PurchaseStatus::Transferred, $this->purchase->fresh()->status());
    }

    public function test_any_logged_account_except_the_sender_can_accept(): void
    {
        $transfer = $this->start([$this->ticket('A1')->pk_evento_funcion_boleto], email: 'luis@gmail.com')['transfer'];
        $other = $this->createCustomer(['correo' => 'otro@gmail.com', 'telefono' => '9930000000']);

        $this->assertRefused(fn () => $this->transfers()->accept($transfer, $this->owner, null, null));
        $this->assertSame(BoletoTraspaso::STATUS_PENDING, $transfer->fresh()->estatus);

        $new = $this->transfers()->accept($transfer->fresh(), $other, null, null);

        $this->assertSame($other->pk_usuario, (int) $new->pk_usuario);
        $this->assertSame($other->pk_usuario, (int) $transfer->fresh()->pk_usuario_destino);
    }

    public function test_phone_transfers_are_refused_while_whatsapp_is_off(): void
    {
        config(['checkout.transfer.whatsapp' => false]);

        $this->expectException(TransferException::class);
        $this->start([$this->ticket('A1')->pk_evento_funcion_boleto], phone: '9937654321');
    }

    public function test_scanned_or_already_pending_tickets_cannot_be_sent(): void
    {
        $a1 = $this->ticket('A1');
        DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', $a1->pk_evento_funcion_boleto)->update(['escaneado' => 1]);
        $this->assertRefused(fn () => $this->start([$a1->pk_evento_funcion_boleto], phone: '9931112233'));

        $a2 = $this->ticket('A2');
        $this->start([$a2->pk_evento_funcion_boleto], phone: '9931112233');
        $this->assertRefused(fn () => $this->start([$a2->pk_evento_funcion_boleto], phone: '9937777777'));
    }

    public function test_table_tickets_cannot_be_sent(): void
    {
        DB::table('eventos_localidades_asientos')->insert(['pk_evento_localidad' => 30, 'cantidad_asientos' => 4]);

        $this->assertRefused(fn () => $this->start([$this->ticket('A1')->pk_evento_funcion_boleto], phone: '9931112233'));
    }

    public function test_race_tickets_can_be_transferred_and_keep_their_runner_registration(): void
    {
        $this->createRaceRegistrationTables();
        Schema::table('evento_boleto_carrera', function (Blueprint $table) {
            foreach (['num_participante', 'fecha_nacimiento', 'talla', 'tipo_sangre', 'tipo_extra', 'tipo_extrab', 'genero', 'discapacidad', 'nombre_emergencia', 'telefono_emergencia'] as $column) {
                $table->string($column)->nullable();
            }
        });
        DB::table('eventos_categorias')->insert(['pk_evento_categoria' => 7, 'carrera' => 1]);
        DB::table('view_eventos')->where('pk_evento', 10)->update(['pk_evento_categoria' => 7]);
        $a1 = $this->ticket('A1');
        DB::table('evento_boleto_carrera')->insert(['pk_evento_compra' => $this->purchase->pk_evento_compra, 'pk_evento_funcion_boleto' => $a1->pk_evento_funcion_boleto, 'nombre' => 'Ana López']);

        $transfer = $this->start([$a1->pk_evento_funcion_boleto], email: 'luis@gmail.com')['transfer'];
        $new = $this->transfers()->accept($transfer, $this->luis, null, null);

        $copy = DB::table('eventos_funciones_boletos')->where('pk_evento_compra', $new->pk_evento_compra)->sole();
        $runner = DB::table('evento_boleto_carrera')->sole();
        $this->assertSame((int) $copy->pk_evento_funcion_boleto, (int) $runner->pk_evento_funcion_boleto);
        $this->assertSame((int) $new->pk_evento_compra, (int) $runner->pk_evento_compra);

        $participants = app(EventReportQuery::class)->raceParticipants(10, null, null);
        $this->assertSame([(int) $copy->pk_evento_funcion_boleto], $participants['registered']->pluck('pk_evento_funcion_boleto')->map(fn ($id) => (int) $id)->all());
        $this->assertNotContains((int) $a1->pk_evento_funcion_boleto, $participants['pending']->pluck('pk_evento_funcion_boleto')->map(fn ($id) => (int) $id)->all());
    }

    public function test_accept_fails_when_a_ticket_changed_meanwhile(): void
    {
        $a1 = $this->ticket('A1');
        $transfer = $this->start([$a1->pk_evento_funcion_boleto], phone: '9931112233')['transfer'];
        DB::table('eventos_funciones_boletos')->where('pk_evento_funcion_boleto', $a1->pk_evento_funcion_boleto)->update(['escaneado' => 1]);

        $this->assertRefused(fn () => $this->transfers()->accept($transfer, $this->luis, null, null));

        $this->assertSame(TicketStatus::Issued->value, (int) $a1->fresh()->pk_evento_funcion_boleto_status);
        $this->assertSame(1, EventosCompras::query()->count());
    }

    public function test_expired_or_cancelled_links_cannot_be_accepted(): void
    {
        ['transfer' => $transfer, 'token' => $token] = $this->start([$this->ticket('A1')->pk_evento_funcion_boleto], phone: '9931112233');
        // Vence al inicio de la función (12-12 20:00), antes de las 72 horas.
        $this->assertSame('2026-12-12 20:00:00', $transfer->vence_fecha->format('Y-m-d H:i:s'));

        Carbon::setTestNow(Carbon::parse('2026-12-12 20:01:00', 'America/Mexico_City'));
        $this->assertSame(BoletoTraspaso::STATUS_EXPIRED, $this->transfers()->find($token)->estatus);
        $this->assertRefused(fn () => $this->transfers()->accept($transfer->fresh(), $this->luis, null, null));

        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00', 'America/Mexico_City'));
        $other = $this->start([$this->ticket('A2')->pk_evento_funcion_boleto], phone: '9931112233')['transfer'];
        $this->transfers()->cancel($other, $this->owner);
        $this->assertSame(BoletoTraspaso::STATUS_CANCELLED, $other->fresh()->estatus);
        $this->assertRefused(fn () => $this->transfers()->accept($other->fresh(), $this->luis, null, null));
    }

    public function test_the_owner_cannot_send_to_himself_or_send_someone_elses_purchase(): void
    {
        $ids = [$this->ticket('A1')->pk_evento_funcion_boleto];
        $this->assertRefused(fn () => $this->start($ids, phone: '9931234567'));
        $this->assertRefused(fn () => $this->start($ids, email: 'ANA@gmail.com'));

        $other = $this->createCustomer(['correo' => 'otro@gmail.com', 'telefono' => '9930000000']);
        $this->assertRefused(fn () => $this->transfers()->start($this->purchase, $other, $ids, null, '9931112233'));
    }

    public function test_accepting_twice_creates_one_purchase(): void
    {
        $transfer = $this->start([$this->ticket('A1')->pk_evento_funcion_boleto], phone: '9931112233')['transfer'];
        $this->transfers()->accept($transfer, $this->luis, null, null);

        $this->assertRefused(fn () => $this->transfers()->accept($transfer->fresh(), $this->luis, null, null));
        $this->assertSame(2, EventosCompras::query()->count());
    }

    private function transfers(): TicketTransfers
    {
        return app(TicketTransfers::class);
    }

    /**
     * @return array{transfer: BoletoTraspaso, token: string}
     */
    private function start(array $ids, ?string $email = null, ?string $phone = null): array
    {
        return $this->transfers()->start($this->purchase, $this->owner, $ids, $email, $phone);
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
            $this->fail('Se esperaba TransferException.');
        } catch (TransferException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
    }

    private function paidPurchase(array $seats): EventosCompras
    {
        $id = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => $this->owner->pk_usuario, 'pk_evento' => 10, 'pk_evento_funcion' => 20,
            'pk_evento_compra_tipo' => PaymentType::Web->value, 'codigo' => (string) Str::uuid(),
            'estatus' => PurchaseStatus::Paid->value, 'total_compra' => 500 * count($seats), 'creacion_fecha' => '2026-12-01 10:00:00',
        ]);
        foreach ($seats as $seat) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $id,
                'pk_evento_funcion_boleto_status' => TicketStatus::Issued->value, 'asiento' => $seat, 'precio' => 500,
                'comision_deboleto' => 40, 'comision_servicio' => 20, 'codigo' => md5($seat.$id),
                'adquisicion_pk_usuario' => $this->owner->pk_usuario, 'adquisicion_fecha' => '2026-12-01 10:00:00',
            ]);
        }

        return EventosCompras::query()->findOrFail($id);
    }

    private function ticket(string $seat): EventosFuncionesBoletos
    {
        return EventosFuncionesBoletos::query()->where('asiento', $seat)->latest('pk_evento_funcion_boleto')->firstOrFail();
    }

    private function ticketIds(): array
    {
        return DB::table('eventos_funciones_boletos')->where('pk_evento_compra', $this->purchase->pk_evento_compra)->pluck('pk_evento_funcion_boleto')->all();
    }
}
