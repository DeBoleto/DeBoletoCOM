<?php

namespace Tests\Feature\Checkout;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class DigitalTicketPreviewTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['boxoffice.event_images_url' => 'https://img.deboleto.test/eventos/']);
        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent(['imagen' => 'concierto.jpg']);

        $customer = $this->createCustomer();
        $purchaseId = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => $customer->pk_usuario, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 3,
            'codigo' => 'TIX1', 'estatus' => 0, 'total_compra' => 500,
        ]);
        DB::table('eventos_funciones_boletos')->insert([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $purchaseId,
            'pk_evento_funcion_boleto_status' => 2, 'asiento' => 'A1', 'precio' => 500, 'codigo' => 'QR1',
        ]);
    }

    public function test_the_shared_ticket_link_previews_the_event(): void
    {
        DB::table('view_eventos')->update(['descripcion' => '<p>La mejor noche del año.</p>']);

        $this->get('/boleto/digital/TIX1')
            ->assertOk()
            ->assertSee('<meta inertia="og:title" property="og:title" content="Concierto de prueba">', false)
            ->assertSee('<meta inertia="og:description" property="og:description" content="La mejor noche del año.">', false)
            ->assertSee('<meta inertia="og:image" property="og:image" content="https://img.deboleto.test/eventos/concierto.jpg">', false)
            ->assertSee('<meta inertia="robots" name="robots" content="noindex, nofollow">', false);
    }

    public function test_without_description_it_says_when_and_where(): void
    {
        $this->get('/boleto/digital/TIX1')
            ->assertOk()
            ->assertSee('content="Boleto digital para Concierto de prueba, 12 de diciembre de 2026 a las 20:00 h en Foro, Villahermosa."', false);
    }
}
