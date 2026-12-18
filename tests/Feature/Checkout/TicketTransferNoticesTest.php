<?php

namespace Tests\Feature\Checkout;

use App\Modules\Checkout\Mail\PurchaseTicketsMail;
use App\Modules\Checkout\Mail\TicketTransferAcceptedMail;
use App\Modules\Checkout\Mail\TicketTransferOfferMail;
use App\Modules\Checkout\Services\TicketTransfers;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class TicketTransferNoticesTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $owner;

    private EventosCompras $purchase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00', 'America/Mexico_City'));
        config(['checkout.transfer.whatsapp' => true]);
        config([
            'services.ultramsg.instance' => 'instance123',
            'services.ultramsg.token' => 'token-prueba',
            'services.ultramsg.base_url' => 'https://api.ultramsg.com',
        ]);
        Mail::fake();
        Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true', 'id' => 555])]);
        $this->createLegacyCheckoutTables();
        $this->createTransferTables();
        Schema::create('compras_whatsapp', function (Blueprint $table) {
            $table->id();
            $table->string('pk_evento_compra');
            $table->string('sid_twilio');
            $table->string('telefono');
            $table->dateTime('fecha');
            $table->integer('enviado')->default(0);
        });
        $this->seedSeatMapEvent();
        $this->owner = $this->createCustomer(['nombre' => 'Ana', 'correo' => 'ana@gmail.com', 'telefono' => '9931234567']);
        $id = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => $this->owner->pk_usuario, 'pk_evento' => 10, 'pk_evento_funcion' => 20,
            'pk_evento_compra_tipo' => PaymentType::Web->value, 'codigo' => (string) Str::uuid(),
            'estatus' => PurchaseStatus::Paid->value, 'total_compra' => 500, 'creacion_fecha' => '2026-12-01 10:00:00',
        ]);
        DB::table('eventos_funciones_boletos')->insert([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $id,
            'pk_evento_funcion_boleto_status' => TicketStatus::Issued->value, 'asiento' => 'A1', 'precio' => 500, 'codigo' => 'abc',
        ]);
        $this->purchase = EventosCompras::query()->findOrFail($id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_link_goes_by_email(): void
    {
        ['token' => $token] = $this->start(email: 'luis@gmail.com');

        Mail::assertSent(TicketTransferOfferMail::class, fn (TicketTransferOfferMail $mail) => $mail->hasTo('luis@gmail.com')
            && $mail->acceptUrl === route('transfer.show', $token)
            && $mail->eventName === 'Concierto de prueba'
            && $mail->senderName === 'Ana'
            && $mail->tickets === 1);
        Http::assertNothingSent();
    }

    public function test_the_link_goes_by_whatsapp(): void
    {
        ['token' => $token] = $this->start(phone: '9931112233');

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/instance123/messages/chat')
            && $request['to'] === '+529931112233'
            && str_contains($request['body'], route('transfer.show', $token))
            && str_contains($request['body'], 'Concierto de prueba'));
        Mail::assertNotSent(TicketTransferOfferMail::class);
    }

    public function test_accepting_tells_the_sender_and_sends_the_tickets(): void
    {
        ['transfer' => $transfer] = $this->start(email: 'luis@gmail.com');

        $luis = $this->createCustomer(['nombre' => 'Luis', 'correo' => 'luis@gmail.com', 'telefono' => '9931112233']);
        $new = app(TicketTransfers::class)->accept($transfer, $luis, null, null);

        Mail::assertSent(TicketTransferAcceptedMail::class, fn (TicketTransferAcceptedMail $mail) => $mail->hasTo('ana@gmail.com') && $mail->tickets === 1);
        Mail::assertSent(PurchaseTicketsMail::class, fn (PurchaseTicketsMail $mail) => $mail->hasTo('luis@gmail.com')
            && $mail->ticketsUrl === route('ticket.shared', $new->codigo));
    }

    public function test_a_failed_notice_does_not_break_the_transfer(): void
    {
        Http::fake(['api.ultramsg.com/*' => Http::response(['error' => 'down'], 500)]);

        ['transfer' => $transfer] = $this->start(phone: '9931112233');

        $this->assertSame('pendiente', $transfer->fresh()->estatus);
    }

    private function start(?string $email = null, ?string $phone = null): array
    {
        $ticket = DB::table('eventos_funciones_boletos')->where('pk_evento_compra', $this->purchase->pk_evento_compra)->value('pk_evento_funcion_boleto');

        return app(TicketTransfers::class)->start($this->purchase, $this->owner, [$ticket], $email, $phone);
    }
}
