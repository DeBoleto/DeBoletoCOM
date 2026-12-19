<?php

namespace Tests\Feature\Checkout;

use App\Modules\BoxOffice\Services\Printing\TicketPresenter;
use App\Modules\Checkout\Events\TicketsTransferred;
use App\Modules\Checkout\Events\TicketTransferOffered;
use App\Modules\Checkout\Mail\TicketTransferOfferMail;
use App\Modules\Checkout\Models\BoletoTraspaso;
use App\Modules\Checkout\Services\TicketTransfers;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Users\Models\Usuarios;
use App\Modules\Users\Services\DigitalTickets;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class TicketTransferHttpTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $owner;

    private EventosCompras $purchase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00', 'America/Mexico_City'));
        Event::fake([TicketTransferOffered::class, TicketsTransferred::class]);
        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->createTransferTables();
        $this->seedSeatMapEvent();
        $this->owner = $this->createCustomer(['nombre' => 'Ana', 'correo' => 'ana@gmail.com', 'telefono' => '9931234567']);
        $id = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => $this->owner->pk_usuario, 'pk_evento' => 10, 'pk_evento_funcion' => 20,
            'pk_evento_compra_tipo' => PaymentType::Web->value, 'codigo' => (string) Str::uuid(),
            'estatus' => PurchaseStatus::Paid->value, 'total_compra' => 1000, 'creacion_fecha' => '2026-12-01 10:00:00',
        ]);
        foreach (['A1', 'A2'] as $seat) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $id,
                'pk_evento_funcion_boleto_status' => TicketStatus::Issued->value, 'asiento' => $seat, 'precio' => 500, 'codigo' => md5($seat),
            ]);
        }
        $this->purchase = EventosCompras::query()->findOrFail($id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_owner_sends_and_cancels_a_transfer(): void
    {
        $this->actingAs($this->owner, 'customer')->get(route('ticket.shared', $this->purchase->codigo))
            ->assertInertia(fn (Assert $page) => $page
                ->where('transfer.transferable', $this->ticketIds())
                ->where('transfer.pending', [])
                ->where('transfer.whatsapp', false));

        $this->post(route('profile.transfers.store', $this->purchase->codigo), ['boletos' => [$this->ticketIds()[0]], 'correo' => 'luis@gmail.com'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $transfer = BoletoTraspaso::query()->sole();
        $this->get(route('ticket.shared', $this->purchase->codigo))
            ->assertInertia(fn (Assert $page) => $page
                ->where('transfer.transferable', [$this->ticketIds()[1]])
                ->where('transfer.pending.0.id', $transfer->pk_boleto_traspaso)
                ->where('transfer.pending.0.destination', 'lu•••@gmail.com'));

        $this->post(route('profile.transfers.cancel', $transfer->pk_boleto_traspaso))->assertSessionHas('success');
        $this->assertSame(BoletoTraspaso::STATUS_CANCELLED, $transfer->fresh()->estatus);
    }

    public function test_only_the_owner_can_send_or_cancel(): void
    {
        $other = $this->createCustomer(['correo' => 'otro@gmail.com', 'telefono' => '9930000000']);

        $this->actingAs($other, 'customer')->post(route('profile.transfers.store', $this->purchase->codigo), ['boletos' => $this->ticketIds(), 'correo' => 'luis@gmail.com'])
            ->assertNotFound();
        $this->get(route('ticket.shared', $this->purchase->codigo))
            ->assertInertia(fn (Assert $page) => $page->where('transfer', null));

        ['transfer' => $transfer] = app(TicketTransfers::class)->start($this->purchase, $this->owner, [$this->ticketIds()[0]], 'luis@gmail.com', null);
        $this->post(route('profile.transfers.cancel', $transfer->pk_boleto_traspaso))->assertSessionHasErrors('traspaso');
        $this->assertSame(BoletoTraspaso::STATUS_PENDING, $transfer->fresh()->estatus);
    }

    public function test_the_request_is_validated(): void
    {
        $this->actingAs($this->owner, 'customer');
        $store = route('profile.transfers.store', $this->purchase->codigo);

        $this->post($store, ['boletos' => [], 'correo' => 'luis@gmail.com'])->assertSessionHasErrors('boletos');
        $this->post($store, ['boletos' => $this->ticketIds()])->assertSessionHasErrors('correo');
        $this->post($store, ['boletos' => $this->ticketIds(), 'correo' => 'no-es-correo'])->assertSessionHasErrors('correo');
        $this->post($store, ['boletos' => $this->ticketIds(), 'telefono' => '9931112233'])->assertSessionHasErrors('correo');
        $this->post($store, ['boletos' => $this->ticketIds(), 'correo' => 'ANA@gmail.com'])->assertSessionHasErrors('boletos');
        $this->assertSame(0, BoletoTraspaso::query()->count());
    }

    public function test_the_recipient_must_log_in_to_accept_and_the_tickets_go_to_that_account(): void
    {
        ['token' => $token] = app(TicketTransfers::class)->start($this->purchase, $this->owner, [$this->ticketIds()[0]], 'luis@gmail.com', null);

        $this->get(route('transfer.show', $token))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Checkout/TransferAccept')
            ->where('status', 'pendiente')
            ->where('sender', 'Ana')
            ->where('event.name', 'Concierto de prueba')
            ->where('destination', 'lu•••@gmail.com')
            ->where('session', 'guest')
            ->has('tickets', 1));

        $this->post(route('transfer.accept', $token))->assertRedirect(route('transfer.login', $token));
        $this->get(route('transfer.login', $token))->assertRedirect(route('home'))->assertSessionHas('auth_required', true);
        $this->assertSame(1, EventosCompras::query()->count());

        $this->actingAs($this->owner, 'customer')->get(route('transfer.show', $token))->assertInertia(fn (Assert $page) => $page->where('session', 'sender'));
        $this->post(route('transfer.accept', $token))->assertSessionHasErrors('traspaso');
        $this->assertSame(1, EventosCompras::query()->count());

        $other = $this->createCustomer(['correo' => 'otro@gmail.com', 'telefono' => '9930000000']);
        $this->actingAs($other, 'customer')->get(route('transfer.login', $token))->assertRedirect(route('transfer.show', $token));
        $this->get(route('transfer.show', $token))->assertInertia(fn (Assert $page) => $page->where('session', 'customer'));
        $response = $this->post(route('transfer.accept', $token));

        $new = EventosCompras::query()->where('pk_evento_compra', '!=', $this->purchase->pk_evento_compra)->sole();
        $this->assertSame((int) $other->pk_usuario, (int) $new->pk_usuario);
        $response->assertRedirect(route('ticket.shared', $new->codigo));
        $this->get(route('transfer.show', $token))->assertInertia(fn (Assert $page) => $page->where('status', 'aceptado'));
        $this->post(route('transfer.accept', $token))->assertSessionHasErrors('traspaso');
        $this->get('/traspaso/'.str_repeat('a', 64))->assertNotFound();
    }

    public function test_logging_in_from_the_link_comes_back_to_the_same_link(): void
    {
        ['token' => $token] = app(TicketTransfers::class)->start($this->purchase, $this->owner, [$this->ticketIds()[0]], 'luis@gmail.com', null);
        $this->createCustomer(['correo' => 'pepe@gmail.com', 'telefono' => '9930000000', 'password' => 'secreto123']);

        $this->from(route('transfer.show', $token))
            ->post(route('customer.login'), ['email' => 'pepe@gmail.com', 'password' => 'secreto123'])
            ->assertRedirect(route('transfer.show', $token));

        $this->get(route('transfer.show', $token))->assertInertia(fn (Assert $page) => $page->where('session', 'customer'));
    }

    public function test_the_original_purchase_shows_the_transferred_ticket_without_qr(): void
    {
        $first = $this->ticketIds()[0];
        ['transfer' => $transfer] = app(TicketTransfers::class)->start($this->purchase, $this->owner, [$first], 'luis@gmail.com', null);
        app(TicketTransfers::class)->accept($transfer, $this->luis(), null, null);

        $this->get(route('ticket.shared', $this->purchase->codigo))->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.id', $first)
            ->where('tickets.0.transferred', true)
            ->where('tickets.0.qr', null)
            ->where('tickets.1.transferred', false));

        $this->actingAs($this->owner, 'customer')->get(route('profile.purchases'))->assertInertia(fn (Assert $page) => $page
            ->where('purchases.0.tickets', 1)
            ->where('purchases.0.transferredTickets', 1));
    }

    public function test_wallet_passes_and_the_pdf_leave_out_transferred_tickets(): void
    {
        Schema::create('view_eventos_localidades', function (Blueprint $table) {
            $table->integer('pk_evento_localidad')->primary();
            $table->integer('pk_evento');
            $table->string('evento_localidad');
            $table->decimal('precio', 14, 2)->default(0);
            $table->decimal('comision', 14, 2)->default(0);
            $table->decimal('comisionWeb', 14, 2)->default(0);
        });
        DB::table('view_eventos_localidades')->insert(['pk_evento_localidad' => 30, 'pk_evento' => 10, 'evento_localidad' => 'Preferente', 'precio' => 500]);
        [$first, $second] = $this->ticketIds();
        ['transfer' => $transfer] = app(TicketTransfers::class)->start($this->purchase, $this->owner, [$first], 'luis@gmail.com', null);
        app(TicketTransfers::class)->accept($transfer, $this->luis(), null, null);

        $this->assertSame([$second], array_column(app(DigitalTickets::class)->walletPass($this->purchase)['tickets'], 'id'));
        $this->assertSame([$second], array_map('intval', array_column(app(TicketPresenter::class)->forPurchase($this->purchase)['boletos'], 'pk_evento_funcion_boleto')));
    }

    public function test_the_link_email_is_sent_right_away_without_the_queue(): void
    {
        Event::fake([TicketsTransferred::class]);
        Queue::fake();
        Mail::fake();

        app(TicketTransfers::class)->start($this->purchase, $this->owner, [$this->ticketIds()[0]], 'luis@gmail.com', null);

        Mail::assertSent(TicketTransferOfferMail::class, fn (TicketTransferOfferMail $mail) => $mail->hasTo('luis@gmail.com'));
        Queue::assertNothingPushed();
    }

    public function test_the_owner_resends_a_pending_link_and_the_old_one_stops_working(): void
    {
        ['transfer' => $transfer, 'token' => $old] = app(TicketTransfers::class)->start($this->purchase, $this->owner, [$this->ticketIds()[0]], 'luis@gmail.com', null);
        Event::fake([TicketTransferOffered::class]);

        $this->actingAs($this->owner, 'customer')->post(route('profile.transfers.resend', $transfer->pk_boleto_traspaso))
            ->assertSessionHas('success');

        $new = null;
        Event::assertDispatched(TicketTransferOffered::class, function (TicketTransferOffered $event) use ($transfer, &$new) {
            $new = $event->token;

            return $event->transferId === $transfer->pk_boleto_traspaso;
        });
        $this->assertNotSame($old, $new);
        $this->get(route('transfer.show', $old))->assertNotFound();
        $this->get(route('transfer.show', $new))->assertOk();
        $this->assertSame(BoletoTraspaso::STATUS_PENDING, $transfer->fresh()->estatus);
    }

    public function test_only_the_owner_can_resend_and_only_while_pending(): void
    {
        ['transfer' => $transfer] = app(TicketTransfers::class)->start($this->purchase, $this->owner, [$this->ticketIds()[0]], 'luis@gmail.com', null);
        $other = $this->createCustomer(['correo' => 'otro@gmail.com', 'telefono' => '9930000000']);

        $this->actingAs($other, 'customer')->post(route('profile.transfers.resend', $transfer->pk_boleto_traspaso))->assertSessionHasErrors('traspaso');

        app(TicketTransfers::class)->cancel($transfer, $this->owner);
        $this->actingAs($this->owner, 'customer')->post(route('profile.transfers.resend', $transfer->pk_boleto_traspaso))->assertSessionHasErrors('traspaso');
    }

    private function luis(): Usuarios
    {
        return Usuarios::query()->where('correo', 'luis@gmail.com')->first()
            ?? $this->createCustomer(['nombre' => 'Luis', 'correo' => 'luis@gmail.com', 'telefono' => '9931112233']);
    }

    /**
     * @return list<int>
     */
    private function ticketIds(): array
    {
        return DB::table('eventos_funciones_boletos')->where('pk_evento_compra', $this->purchase->pk_evento_compra)
            ->orderBy('pk_evento_funcion_boleto')->pluck('pk_evento_funcion_boleto')->map(fn ($id) => (int) $id)->all();
    }
}
