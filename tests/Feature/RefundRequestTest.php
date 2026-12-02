<?php

namespace Tests\Feature;

use App\Modules\Users\Models\Usuarios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class RefundRequestTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->createRefundTables();
        $this->seedSeatMapEvent();
        DB::table('eventos')->update(['pk_evento_status' => 4]);
        Storage::fake('local');

        DB::table('eventos_funciones')->insert(['pk_evento_funcion' => 20, 'pk_evento' => 10, 'fecha' => '2026-12-12 20:00:00']);
        $this->customer = $this->createCustomer();
        $this->purchase(500, 3);
    }

    public function test_web_purchase_is_validated_with_the_account_email(): void
    {
        $this->post('/reembolsos/validar', ['folio' => 500, 'correo' => 'otro@gmail.com'])
            ->assertSessionHasErrors(['correo' => 'El correo no coincide con el de la cuenta que hizo la compra.']);

        $this->post('/reembolsos/validar', ['folio' => 500, 'correo' => 'ANA@gmail.com'])->assertRedirect('/reembolsos');

        $this->get('/reembolsos')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Refunds/Index')
                ->where('purchase.id', 500)
                ->where('purchase.boxOffice', false)
                ->where('purchase.refundable', 1000)
                ->has('purchase.tickets', 2));
    }

    public function test_only_paid_purchases_of_cancelled_events_can_be_refunded(): void
    {
        DB::table('eventos')->update(['pk_evento_status' => 2]);
        $this->check(500)->assertSessionHasErrors('folio');

        DB::table('eventos')->update(['pk_evento_status' => 4, 'reembolsado' => 1]);
        $this->check(500)->assertSessionHasErrors(['folio' => 'El plazo para solicitar reembolsos de este evento ya terminó.']);

        DB::table('eventos')->update(['reembolsado' => 0]);
        $this->purchase(501, 4);
        $this->check(501)->assertSessionHasErrors(['folio' => 'Los boletos de cortesía no se reembolsan.']);

        $this->check(999)->assertSessionHasErrors('folio');
    }

    public function test_request_is_saved_with_validated_bank_data_and_private_files(): void
    {
        $this->check(500);

        $this->post('/reembolsos/solicitud', $this->bankData(['tarjeta' => '4152 3135 1234 5678']))
            ->assertSessionHasErrors(['tarjeta' => 'El número de tarjeta no es válido. Revisa los 16 dígitos.']);

        $this->post('/reembolsos/solicitud', $this->bankData())
            ->assertRedirect('/reembolsos')
            ->assertSessionHas('refunds.submitted.folio', 500);

        $request = DB::table('reembolso_compra')->sole();
        $this->assertSame('Ana López Pérez', $request->titular_tarjeta);
        $this->assertSame('4242424242424242', $request->tarjeta);
        $this->assertSame('9931234567', $request->telefono);
        $this->assertSame(0, (int) $request->estatus);
        $this->assertNull($request->boletos);
        Storage::disk('local')->assertExists($request->ine);

        $this->check(500)->assertSessionHasErrors('folio');
    }

    public function test_box_office_purchases_need_a_photo_of_the_tickets(): void
    {
        $this->purchase(502, 1);
        $this->post('/reembolsos/validar', ['folio' => 502, 'correo' => 'cliente@gmail.com'])->assertSessionHasNoErrors();

        $this->post('/reembolsos/solicitud', $this->bankData())->assertSessionHasErrors('boletos');

        $this->post('/reembolsos/solicitud', $this->bankData(['boletos' => UploadedFile::fake()->create('boletos.jpg', 200, 'image/jpeg')]))->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('reembolso_compra')->value('boletos'));
    }

    public function test_customer_tracks_the_request_and_sees_it_refunded_by_admin(): void
    {
        $this->check(500);
        $this->post('/reembolsos/solicitud', $this->bankData());
        $requestId = (int) DB::table('reembolso_compra')->value('pk_reembolso_compra');

        $this->post('/reembolsos/consultar', ['folio' => 500, 'correo' => 'otro@gmail.com'])->assertSessionHasErrors('folio');
        $this->post('/reembolsos/consultar', ['folio' => 500, 'correo' => 'ana@gmail.com'])->assertRedirect('/reembolsos?pestana=consultar');
        $this->get('/reembolsos?pestana=consultar')
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'track')->where('tracked.request.refunded', false));

        config(['boxoffice.enforce_menu_privileges' => false]);
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        $this->actingAs($admin, 'admin')
            ->withSession(['backoffice.menu.admin' => []])
            ->post("/dashboard/eventos/10/reembolsos/{$requestId}/reembolsar", ['comprobante' => UploadedFile::fake()->create('deposito.pdf', 20, 'application/pdf')])
            ->assertSessionHas('success');

        $this->assertSame(2, (int) DB::table('reembolso_compra')->value('estatus'));
        $this->assertSame(3, (int) DB::table('eventos_compras')->where('pk_evento_compra', 500)->value('estatus'));

        $this->get('/reembolsos?pestana=consultar')
            ->assertInertia(fn (Assert $page) => $page->where('tracked.request.refunded', true)->where('tracked.request.hasReceipt', true));
        $this->get('/reembolsos/comprobante')->assertOk();
    }

    private function check(int $folio)
    {
        return $this->post('/reembolsos/validar', ['folio' => $folio, 'correo' => 'ana@gmail.com']);
    }

    private function purchase(int $id, int $type): void
    {
        DB::table('eventos_compras')->insert([
            'pk_evento_compra' => $id, 'pk_usuario' => $this->customer->pk_usuario, 'pk_evento' => 10,
            'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => $type, 'estatus' => 0,
        ]);

        foreach (['A1', 'A2'] as $seat) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento_compra' => $id, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30,
                'pk_evento_funcion_boleto_status' => 2, 'asiento' => $seat, 'precio' => 500, 'comision_deboleto' => 40,
                'cortesia' => $type === 4 ? 1 : 0,
            ]);
        }
    }

    private function bankData(array $overrides = []): array
    {
        return $overrides + [
            'titular' => '  Ana   López Pérez ',
            'banco' => 1,
            'tarjeta' => '4242 4242 4242 4242',
            'correo' => 'ana@gmail.com',
            'telefono' => '993 123 4567',
            'ine' => UploadedFile::fake()->create('ine.jpg', 200, 'image/jpeg'),
            'acepto' => true,
        ];
    }
}
