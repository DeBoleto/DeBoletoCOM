<?php

namespace Tests\Feature\BoxOffice;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class PurchaseCustomerTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private int $purchaseId;

    private $seller;

    protected function setUp(): void
    {
        parent::setUp();

        config(['boxoffice.enforce_menu_privileges' => false]);
        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();

        $this->seller = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'vendedor@deboleto.mx', 'telefono' => '9930000000']);
        $this->purchaseId = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => $this->seller->pk_usuario, 'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_compra_tipo' => 1,
            'codigo' => 'TAQ123', 'estatus' => 0, 'total_compra' => 500, 'creacion_pk_usuario' => $this->seller->pk_usuario,
        ]);
    }

    public function test_only_the_phone_is_required_and_blank_names_default_to_a_dot(): void
    {
        $this->assign(['nombre' => '  ', 'apellido' => '', 'telefono' => '993 555 1234', 'correo' => ''])
            ->assertOk()
            ->assertJsonPath('customer.created', true);

        $customer = DB::table('usuarios')->where('telefono', '9935551234')->first();
        $this->assertSame('.', $customer->nombre);
        $this->assertSame('.', $customer->apellido_paterno);
        $this->assertNull($customer->correo);
        $this->assertSame($customer->pk_usuario, DB::table('eventos_compras')->where('pk_evento_compra', $this->purchaseId)->value('pk_usuario'));
    }

    public function test_two_customers_without_email_can_be_registered(): void
    {
        $this->assign(['telefono' => '9935551234'])->assertOk();
        $this->assign(['telefono' => '9935559999'])->assertOk()->assertJsonPath('customer.created', true);

        $this->assertSame(2, DB::table('usuarios')->whereIn('telefono', ['9935551234', '9935559999'])->whereNull('correo')->count());
    }

    public function test_an_existing_customer_is_found_by_phone_without_email(): void
    {
        $existing = $this->createCustomer(['correo' => 'ana@gmail.com', 'telefono' => '9931234567']);

        $this->assign(['telefono' => '9931234567'])
            ->assertOk()
            ->assertJsonPath('customer.created', false)
            ->assertJsonPath('customer.email', 'ana@gmail.com');

        $this->assertSame('Ana', DB::table('usuarios')->where('pk_usuario', $existing->pk_usuario)->value('nombre'));
    }

    public function test_the_phone_is_still_required(): void
    {
        $this->assign(['nombre' => 'Ana', 'apellido' => 'López', 'correo' => 'ana@gmail.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('telefono')
            ->assertJsonMissingValidationErrors(['nombre', 'apellido', 'correo']);
    }

    private function assign(array $data)
    {
        return $this->actingAs($this->seller, 'boxoffice')
            ->withSession(['backoffice.menu.boxoffice' => []])
            ->postJson(route('boxoffice.tickets.purchase.customer', $this->purchaseId), $data);
    }
}
