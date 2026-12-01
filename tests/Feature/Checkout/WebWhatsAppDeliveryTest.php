<?php

namespace Tests\Feature\Checkout;

use App\Modules\Checkout\Events\WebPurchasePaid;
use App\Modules\Checkout\Listeners\DeliverPurchaseTickets;
use App\Modules\Checkout\Mail\PurchaseTicketsMail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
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
    }

    public function test_a_rejected_whatsapp_is_logged_and_the_email_still_goes_out(): void
    {
        Http::fake(['api.ultramsg.com/*' => Http::response(['error' => 'Wrong token'], 401)]);

        $this->deliver('9931112233');

        $this->assertDatabaseHas('compras_whatsapp', ['pk_evento_compra' => 'WEB123', 'sid_twilio' => '0', 'enviado' => 0]);
        Mail::assertSent(PurchaseTicketsMail::class);
    }

    public function test_nothing_is_sent_by_whatsapp_when_the_customer_did_not_ask(): void
    {
        Http::fake();

        $this->deliver(null);

        Http::assertNothingSent();
        Mail::assertSent(PurchaseTicketsMail::class);
    }

    private function deliver(?string $phone): void
    {
        app(DeliverPurchaseTickets::class)->handle(new WebPurchasePaid($this->purchaseId, $phone));
    }
}
