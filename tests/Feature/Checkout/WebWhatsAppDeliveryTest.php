<?php

namespace Tests\Feature\Checkout;

use App\Modules\Checkout\Events\WebPurchasePaid;
use App\Modules\Checkout\Listeners\DeliverPurchaseTickets;
use App\Modules\Checkout\Mail\PurchaseTicketsMail;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class WebWhatsAppDeliveryTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private int $purchaseId;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ultramsg.instance' => 'instance123',
            'services.ultramsg.token' => 'token-prueba',
            'services.ultramsg.base_url' => 'https://api.ultramsg.com',
            'boxoffice.digital_ticket_url' => 'https://deboleto.test/boleto/digital/',
        ]);
        Mail::fake();
        config(['checkout.purchase_email' => true]);
        $this->createLegacyCheckoutTables();
        Schema::create('compras_whatsapp', function (Blueprint $table) {
            $table->id();
            $table->string('pk_evento_compra');
            $table->string('sid_twilio');
            $table->string('telefono');
            $table->dateTime('fecha');
            $table->integer('enviado')->default(0);
        });

        $this->seedSeatMapEvent();
        $customer = $this->createCustomer();
        $this->purchaseId = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => $customer->pk_usuario, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 3,
            'codigo' => 'WEB123', 'estatus' => 1, 'total_compra' => 500,
        ]);

        foreach (['A1' => TicketStatus::Issued, 'A2' => TicketStatus::Issued, 'A3' => TicketStatus::Replaced] as $seat => $status) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'asiento' => $seat,
                'pk_evento_funcion_boleto_status' => $status->value, 'pk_evento_compra' => $this->purchaseId, 'impresion' => 0,
            ]);
        }
    }

    public function test_a_paid_web_purchase_sends_the_ticket_link_by_whatsapp(): void
    {
        Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true', 'message' => 'ok', 'id' => 987])]);

        $this->deliver('9931112233');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.ultramsg.com/instance123/messages/image'
            && $request['token'] === 'token-prueba'
            && $request['to'] === '+529931112233'
            && str_contains($request['caption'], 'Concierto de prueba')
            && str_contains($request['caption'], 'https://deboleto.test/boleto/digital/WEB123'));

        $this->assertDatabaseHas('compras_whatsapp', ['pk_evento_compra' => 'WEB123', 'telefono' => '9931112233', 'sid_twilio' => '987', 'enviado' => 1]);
        Mail::assertSent(PurchaseTicketsMail::class);
        $this->assertSame(['A1' => 1, 'A2' => 1, 'A3' => 0], $this->printed());
    }

    public function test_the_paid_event_delivers_right_after_the_response_without_the_queue(): void
    {
        Queue::fake();
        Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true', 'message' => 'ok', 'id' => 987])]);

        WebPurchasePaid::dispatch($this->purchaseId, '9931112233');

        Mail::assertNothingSent();
        Http::assertNothingSent();

        app(DeferredCallbackCollection::class)->invoke();

        Queue::assertNotPushed(CallQueuedListener::class, fn (CallQueuedListener $job) => $job->class === DeliverPurchaseTickets::class);
        Mail::assertSent(PurchaseTicketsMail::class);
        Http::assertSentCount(1);
    }

    public function test_a_rejected_whatsapp_is_logged_and_the_email_still_goes_out(): void
    {
        Http::fake(['api.ultramsg.com/*' => Http::response(['error' => 'Wrong token'], 401)]);

        $this->deliver('9931112233');

        $this->assertDatabaseHas('compras_whatsapp', ['pk_evento_compra' => 'WEB123', 'sid_twilio' => '0', 'enviado' => 0]);
        Mail::assertSent(PurchaseTicketsMail::class);
        $this->assertSame(['A1' => 0, 'A2' => 0, 'A3' => 0], $this->printed());
    }

    public function test_nothing_is_sent_by_whatsapp_when_the_customer_did_not_ask(): void
    {
        Http::fake();

        $this->deliver(null);

        Http::assertNothingSent();
        Mail::assertSent(PurchaseTicketsMail::class);
        $this->assertSame(['A1' => 0, 'A2' => 0, 'A3' => 0], $this->printed());
    }

    public function test_olmecas_events_are_not_sent_by_whatsapp(): void
    {
        Http::fake();
        DB::table('eventos')->where('pk_evento', 10)->update(['pk_evento_categoria' => 1, 'bono' => 0]);

        $this->deliver('9931112233');

        Http::assertNothingSent();
        Mail::assertSent(PurchaseTicketsMail::class);
        $this->assertDatabaseCount('compras_whatsapp', 0);
        $this->assertSame(['A1' => 0, 'A2' => 0, 'A3' => 0], $this->printed());
    }

    public function test_olmecas_bond_events_are_still_sent_by_whatsapp(): void
    {
        Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true', 'id' => 55])]);
        DB::table('eventos')->where('pk_evento', 10)->update(['pk_evento_categoria' => 1, 'bono' => 1]);
        DB::table('view_eventos')->where('pk_evento', 10)->update(['pk_evento_categoria' => 1, 'bono' => 1]);

        $this->deliver('9931112233');

        Http::assertSent(fn (Request $request) => str_contains($request['caption'], 'registro de tu(s) bono(s)'));
        $this->assertDatabaseHas('compras_whatsapp', ['pk_evento_compra' => 'WEB123', 'enviado' => 1]);
    }

    public function test_whatsapp_is_still_sent_when_the_email_fails(): void
    {
        Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true', 'id' => 77])]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP caído'));

        $this->deliver('9931112233');

        $this->assertDatabaseHas('compras_whatsapp', ['pk_evento_compra' => 'WEB123', 'sid_twilio' => '77', 'enviado' => 1]);
        $this->assertSame(['A1' => 1, 'A2' => 1, 'A3' => 0], $this->printed());
    }

    public function test_email_can_be_turned_off_and_whatsapp_still_goes_out(): void
    {
        config(['checkout.purchase_email' => false]);
        Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true', 'id' => 88])]);

        $this->deliver('9931112233');

        Mail::assertNothingSent();
        $this->assertDatabaseHas('compras_whatsapp', ['pk_evento_compra' => 'WEB123', 'sid_twilio' => '88', 'enviado' => 1]);
    }

    private function printed(): array
    {
        return DB::table('eventos_funciones_boletos')->orderBy('asiento')->pluck('impresion', 'asiento')->map(fn ($value) => (int) $value)->all();
    }

    private function deliver(?string $phone): void
    {
        app(DeliverPurchaseTickets::class)->handle(new WebPurchasePaid($this->purchaseId, $phone));
    }
}
