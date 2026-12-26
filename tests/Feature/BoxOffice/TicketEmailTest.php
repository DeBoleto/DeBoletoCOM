<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Mail\DigitalTicketsMail;
use App\Modules\Checkout\Mail\PurchaseTicketsMail;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class TicketEmailTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private int $purchaseId;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'boxoffice.enforce_menu_privileges' => false,
            'boxoffice.digital_ticket_url' => 'https://deboleto.test/boleto/digital/',
        ]);
        Mail::fake();
        $this->withoutVite();
        $this->createLegacyCheckoutTables();

        Schema::table('eventos_compras', function (Blueprint $table) {
            $table->string('entrega_medio')->nullable();
            $table->dateTime('entrega_fecha')->nullable();
            $table->integer('entrega_pk_usuario')->nullable();
        });

        $this->seedSeatMapEvent();
        $this->purchaseId = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => 1, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 1,
            'codigo' => 'TAQ123', 'estatus' => 0, 'total_compra' => 500,
        ]);
    }

    public function test_sales_send_tickets_emails_the_digital_ticket_link(): void
    {
        $this->actingAs($this->admin(), 'boxoffice')
            ->withSession(['backoffice.menu.boxoffice' => []])
            ->post(route('boxoffice.sales.mail.send'), ['folio' => $this->purchaseId, 'email' => 'cliente@gmail.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertLinkMailSent('cliente@gmail.com');
    }

    public function test_emailing_the_tickets_marks_the_pending_ones_as_delivered(): void
    {
        foreach ([TicketStatus::Pending, TicketStatus::Pending, TicketStatus::Transferred] as $index => $status) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $this->purchaseId,
                'pk_evento_funcion_boleto_status' => $status->value, 'asiento' => "A{$index}", 'precio' => 250,
            ]);
        }

        $this->actingAs($this->admin(), 'boxoffice')
            ->withSession(['backoffice.menu.boxoffice' => []])
            ->post(route('boxoffice.sales.mail.send'), ['folio' => $this->purchaseId, 'email' => 'cliente@gmail.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            [TicketStatus::Issued->value, TicketStatus::Issued->value, TicketStatus::Transferred->value],
            DB::table('eventos_funciones_boletos')->where('pk_evento_compra', $this->purchaseId)->orderBy('asiento')
                ->pluck('pk_evento_funcion_boleto_status')->map(fn ($status) => (int) $status)->all(),
        );
    }

    public function test_sale_completion_emails_the_digital_ticket_link(): void
    {
        $this->actingAs($this->admin(), 'boxoffice')
            ->withSession(['backoffice.menu.boxoffice' => []])
            ->postJson(route('boxoffice.tickets.purchase.email', $this->purchaseId), ['correo' => 'cliente@gmail.com'])
            ->assertOk()
            ->assertJson(['message' => 'Los boletos se enviaron a cliente@gmail.com.']);

        $this->assertLinkMailSent('cliente@gmail.com');
    }

    public function test_sale_completion_rejects_an_invalid_email(): void
    {
        $this->actingAs($this->admin(), 'boxoffice')
            ->withSession(['backoffice.menu.boxoffice' => []])
            ->postJson(route('boxoffice.tickets.purchase.email', $this->purchaseId), ['correo' => 'no-es-correo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('correo');

        Mail::assertNothingSent();
    }

    private function assertLinkMailSent(string $email): void
    {
        Mail::assertNotSent(DigitalTicketsMail::class);
        Mail::assertSent(PurchaseTicketsMail::class, function (PurchaseTicketsMail $mail) use ($email) {
            return $mail->hasTo($email)
                && $mail->ticketsUrl === 'https://deboleto.test/boleto/digital/TAQ123'
                && $mail->reference === 'TAQ123'
                && $mail->eventName === 'Concierto de prueba'
                && $mail->attachments === [] && $mail->rawAttachments === [];
        });

        $this->assertSame('correo', DB::table('eventos_compras')->where('pk_evento_compra', $this->purchaseId)->value('entrega_medio'));
    }

    private function admin()
    {
        return $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
    }
}
