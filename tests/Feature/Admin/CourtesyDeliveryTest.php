<?php

namespace Tests\Feature\Admin;

use App\Modules\BoxOffice\Services\Checkout\CheckoutState;
use App\Modules\BoxOffice\Services\Checkout\CheckoutStore;
use App\Modules\BoxOffice\Services\Checkout\TicketLine;
use App\Modules\Orders\Enums\DeliveryMethod;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class CourtesyDeliveryTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private Usuarios $admin;

    private int $purchaseId;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'boxoffice.enforce_menu_privileges' => false,
            'services.ultramsg.instance' => 'instance123',
            'services.ultramsg.token' => 'token-prueba',
            'services.ultramsg.base_url' => 'https://api.ultramsg.com',
            'boxoffice.digital_ticket_url' => 'https://deboleto.test/boleto/digital/',
        ]);
        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        Schema::create('compras_whatsapp', function (Blueprint $table) {
            $table->id();
            $table->string('pk_evento_compra');
            $table->string('sid_twilio');
            $table->string('telefono');
            $table->dateTime('fecha');
            $table->integer('enviado')->default(0);
        });
        Schema::create('view_eventos_localidades', function (Blueprint $table) {
            $table->integer('pk_evento_localidad')->primary();
            $table->integer('pk_evento');
            $table->string('evento_localidad');
            $table->decimal('precio', 14, 2)->default(0);
            $table->decimal('comision', 14, 2)->default(0);
            $table->decimal('comisionWeb', 14, 2)->default(0);
        });
        Schema::table('eventos_compras', function (Blueprint $table) {
            $table->string('entrega_medio')->nullable();
            $table->dateTime('entrega_fecha')->nullable();
            $table->integer('entrega_pk_usuario')->nullable();
        });
        Schema::create('boletos_formato_tipo', function (Blueprint $table) {
            $table->integer('pk_boleto_formato_tipo')->primary();
            $table->string('boleto_formato_tipo')->nullable();
            $table->string('vista')->nullable();
        });
        $this->seedSeatMapEvent();
        DB::table('view_eventos_localidades')->insert(['pk_evento_localidad' => 30, 'pk_evento' => 10, 'evento_localidad' => 'Preferente', 'precio' => 500]);

        $this->admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        $this->purchaseId = DB::table('eventos_compras')->insertGetId([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => PaymentType::Courtesy->value, 'codigo' => 'CORTESIA1', 'total_compra' => 0,
        ]);

        foreach (['A1', 'A2', 'A3'] as $seat) {
            DB::table('eventos_funciones_boletos')->insert([
                'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $this->purchaseId,
                'pk_evento_funcion_boleto_status' => TicketStatus::Pending->value, 'asiento' => $seat, 'precio' => 0, 'cortesia' => 1,
                'impresion' => 0, 'codigo' => 'QR'.$seat,
            ]);
        }
    }

    public function test_the_done_page_offers_the_digital_options(): void
    {
        $this->asAdmin()->get('/dashboard/eventos/cortesias/10/listo')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BoxOffice/Shared/Delivered')
                ->where('digitalRoute', 'admin.events.courtesies.digital')
                ->where('zipRoute', 'admin.events.courtesies.zip')
                ->where('whatsappRoute', 'admin.events.courtesies.whatsapp'));
    }

    #[RequiresPhpExtension('gd')]
    public function test_the_zip_has_one_pdf_per_ticket(): void
    {
        $response = $this->asAdmin()->get('/dashboard/eventos/cortesias/10/zip')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/zip')
            ->assertHeader('Content-Disposition', "attachment; filename=\"compra-{$this->purchaseId}-boletos.zip\"");

        $names = $this->zipEntries($response->getContent());
        $this->assertSame([
            "compra-{$this->purchaseId}-boleto-01-A1.pdf",
            "compra-{$this->purchaseId}-boleto-02-A2.pdf",
            "compra-{$this->purchaseId}-boleto-03-A3.pdf",
        ], array_keys($names));

        $this->assertDelivered(DeliveryMethod::Digital, printed: 0);
    }

    #[RequiresPhpExtension('gd')]
    public function test_the_single_pdf_downloads_the_whole_folio(): void
    {
        $this->asAdmin()->get('/dashboard/eventos/cortesias/10/digital')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertDelivered(DeliveryMethod::Digital, printed: 0);
    }

    public function test_whatsapp_sends_the_digital_ticket_link_like_web_purchases(): void
    {
        Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true', 'id' => 555])]);

        $this->asAdmin()->postJson('/dashboard/eventos/cortesias/10/whatsapp', ['telefono' => '993 111 2233'])
            ->assertOk()
            ->assertJson(['message' => 'Las cortesías se enviaron por WhatsApp.']);

        Http::assertSent(fn (Request $request) => $request['to'] === '+529931112233'
            && str_contains($request['caption'], 'https://deboleto.test/boleto/digital/CORTESIA1'));
        $this->assertDatabaseHas('compras_whatsapp', ['pk_evento_compra' => 'CORTESIA1', 'telefono' => '9931112233', 'enviado' => 1]);
        $this->assertDelivered(DeliveryMethod::WhatsApp, printed: 1);

        $this->asAdmin()->postJson('/dashboard/eventos/cortesias/10/whatsapp', ['telefono' => '123'])->assertJsonValidationErrors('telefono');
    }

    public function test_without_created_courtesies_there_is_nothing_to_deliver(): void
    {
        $this->actingAs($this->admin, 'admin')->withSession(['backoffice.menu.admin' => []])
            ->get('/dashboard/eventos/cortesias/10/zip')
            ->assertNotFound();
    }

    private function assertDelivered(DeliveryMethod $method, int $printed): void
    {
        $this->assertSame($method->value, DB::table('eventos_compras')->where('pk_evento_compra', $this->purchaseId)->value('entrega_medio'));
        $this->assertSame(
            [TicketStatus::Issued->value],
            DB::table('eventos_funciones_boletos')->where('pk_evento_compra', $this->purchaseId)->distinct()->pluck('pk_evento_funcion_boleto_status')->map(fn ($status) => (int) $status)->all(),
        );
        $this->assertSame([$printed], DB::table('eventos_funciones_boletos')->where('pk_evento_compra', $this->purchaseId)->distinct()->pluck('impresion')->map(fn ($value) => (int) $value)->all());
    }

    /**
     * Nombres de archivo del directorio central del ZIP, sin depender de ext-zip.
     *
     * @return array<string, true>
     */
    private function zipEntries(string $zip): array
    {
        $names = [];
        $offset = 0;

        while (($offset = strpos($zip, "PK\x01\x02", $offset)) !== false) {
            $length = unpack('v', substr($zip, $offset + 28, 2))[1];
            $names[substr($zip, $offset + 46, $length)] = true;
            $offset += 46 + $length;
        }

        return $names;
    }

    private function asAdmin(): static
    {
        $state = new CheckoutState(10, 20, PaymentType::Courtesy, [
            TicketLine::courtesy(30, 'Preferente', 'A1'),
            TicketLine::courtesy(30, 'Preferente', 'A2'),
            TicketLine::courtesy(30, 'Preferente', 'A3'),
        ], purchaseId: $this->purchaseId);

        Cache::put(CheckoutStore::cacheKey('prueba', 'admin.courtesy', 'event.10'), $state->toArray());

        return $this->actingAs($this->admin, 'admin')->withSession([
            'backoffice.menu.admin' => [],
            CheckoutStore::SCOPE_KEY => 'prueba',
        ]);
    }
}
