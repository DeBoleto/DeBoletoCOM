<?php

namespace Tests\Feature\Admin;

use App\Modules\BoxOffice\Models\CajaApertura;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class CashCutReviewTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    private const REVIEWER_MENU = [[
        'label' => 'Caja',
        'icon' => null,
        'items' => [['label' => 'Cortes de caja', 'url' => '/dashboard/cortes-caja', 'section' => 'cortes-caja']],
    ]];

    protected function setUp(): void
    {
        parent::setUp();

        config(['boxoffice.enforce_menu_privileges' => false]);
        $this->withoutVite();
        $this->createLegacyCheckoutTables();
        $this->createCashRegisterTables();
    }

    public function test_the_cashier_closes_the_register_without_a_supervisor(): void
    {
        $cashier = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'cajero@deboleto.mx']);
        $register = $this->register($cashier, ['estatus' => CajaApertura::STATUS_OPEN, 'monto_apertura' => 500]);

        $this->actingAs($cashier, 'boxoffice')->withSession(['backoffice.menu.boxoffice' => []])
            ->post('/boxoffice/caja/cerrar', ['efectivo_contado' => 480, 'comentario' => 'Faltan 20'])
            ->assertRedirect("/boxoffice/caja/cortes/{$register}")
            ->assertSessionHasNoErrors();

        $row = DB::table('cajas_aperturas')->where('pk_caja_apertura', $register)->first();
        $this->assertSame(CajaApertura::STATUS_CLOSED, (int) $row->estatus);
        $this->assertSame(CajaApertura::REVIEW_PENDING, (int) $row->revision_estatus);
        $this->assertNull($row->cierre_pk_usuario_autoriza);
        $this->assertEquals(-20, (float) $row->diferencia);

        $this->actingAs($cashier, 'boxoffice')->withSession(['backoffice.menu.boxoffice' => []])
            ->get("/boxoffice/caja/cortes/{$register}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('register.review.label', 'Pendiente de revisión'));
    }

    public function test_the_cashier_counts_blind_while_the_register_is_open(): void
    {
        $cashier = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'cajero@deboleto.mx']);
        $register = $this->register($cashier, ['estatus' => CajaApertura::STATUS_OPEN, 'monto_apertura' => 500]);
        $this->sale($register, $cashier);

        // Ni sus compras ni cuántos boletos lleva: no cuadra el efectivo con lo que marca el sistema.
        $this->asCashier($cashier)->get('/boxoffice/caja')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BoxOffice/CashRegister/Show')
                ->where('reveal', false)
                ->where('purchases', [])
                ->where('totals', [])
                ->where('register.difference', null));
    }

    public function test_the_cashier_answers_an_observation_and_the_cut_is_reviewed_again(): void
    {
        $cashier = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'cajero@deboleto.mx']);
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        $register = $this->register($cashier, ['efectivo_contado' => 480, 'diferencia' => -20]);
        $this->asAdmin($admin)->post("/dashboard/cortes-caja/{$register}/observacion", ['observacion' => 'Faltan $20; repónlos en caja.']);

        $this->asCashier($cashier)->get("/boxoffice/caja/cortes/{$register}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('register.review.canAnswer', true)
                ->where('register.review.observation', 'Faltan $20; repónlos en caja.')
                ->where('reveal', false));

        $this->asCashier($cashier)->post("/boxoffice/caja/cortes/{$register}/respuesta", ['respuesta' => '  Repuse los $20 con el supervisor.  '])
            ->assertRedirect("/boxoffice/caja/cortes/{$register}")
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cajas_aperturas', [
            'pk_caja_apertura' => $register,
            'revision_estatus' => CajaApertura::REVIEW_PENDING,
            'respuesta_cajero' => 'Repuse los $20 con el supervisor.',
        ]);
        $this->asCashier($cashier)->get("/boxoffice/caja/cortes/{$register}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('register.review.label', 'Observación atendida')
                ->where('register.review.canAnswer', false)
                ->where('reveal', false));

        // El administrador ve la respuesta; una observación nueva espera otra respuesta.
        $this->asAdmin($admin)->get("/dashboard/cortes-caja/{$register}")
            ->assertInertia(fn (Assert $page) => $page->where('cut.review.answer', 'Repuse los $20 con el supervisor.'));
        $this->asAdmin($admin)->post("/dashboard/cortes-caja/{$register}/observacion", ['observacion' => 'Falta el comprobante.']);
        $this->assertDatabaseHas('cajas_aperturas', ['pk_caja_apertura' => $register, 'revision_estatus' => CajaApertura::REVIEW_OBSERVED, 'respuesta_cajero' => null]);
    }

    public function test_only_the_cashier_answers_and_only_observed_cuts(): void
    {
        $cashier = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'cajero@deboleto.mx']);
        $other = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'otro@deboleto.mx']);
        $pending = $this->register($cashier);
        $observed = $this->register($cashier, ['revision_estatus' => CajaApertura::REVIEW_OBSERVED, 'revision_observacion' => 'Revisa el fondo']);

        $this->asCashier($cashier)->post("/boxoffice/caja/cortes/{$pending}/respuesta", ['respuesta' => 'Listo'])
            ->assertSessionHasErrors('respuesta');
        $this->asCashier($other)->post("/boxoffice/caja/cortes/{$observed}/respuesta", ['respuesta' => 'Listo'])
            ->assertNotFound();
        $this->asCashier($cashier)->post("/boxoffice/caja/cortes/{$observed}/respuesta", ['respuesta' => ''])
            ->assertSessionHasErrors('respuesta');

        $this->assertDatabaseHas('cajas_aperturas', ['pk_caja_apertura' => $observed, 'revision_estatus' => CajaApertura::REVIEW_OBSERVED, 'respuesta_cajero' => null]);
    }

    public function test_administrators_see_everything_even_their_own_register(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        $register = $this->register($admin, ['estatus' => CajaApertura::STATUS_OPEN, 'monto_apertura' => 500]);
        $this->sale($register, $admin);

        $this->asCashier($admin)->get('/boxoffice/caja')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reveal', true)
                ->has('purchases', 1)
                ->where('purchases.0.total', 1000)
                ->where('totals.cash', 1000)
                ->where('totals.expectedCash', 1500));
    }

    private function sale(int $register, Usuarios $seller): void
    {
        $purchase = DB::table('eventos_compras')->insertGetId([
            'pk_usuario' => $seller->pk_usuario, 'pk_evento' => 10, 'pk_evento_funcion' => 20,
            'pk_evento_compra_tipo' => 1, 'codigo' => 'CAJA1', 'estatus' => 0, 'total_compra' => 1000,
            'creacion_fecha' => now()->toDateTimeString(),
        ]);
        DB::table('eventos_funciones_boletos')->insert([
            'pk_evento' => 10, 'pk_evento_funcion' => 20, 'pk_evento_localidad' => 30, 'pk_evento_compra' => $purchase,
            'pk_evento_funcion_boleto_status' => 1, 'asiento' => 'A1', 'precio' => 1000, 'cortesia' => 0, 'ocultar' => 0,
        ]);
        DB::table('cajas_aperturas_compras')->insert(['pk_caja_apertura' => $register, 'pk_evento_compra' => $purchase]);
    }

    public function test_the_cashier_sees_the_result_only_after_the_approval(): void
    {
        $cashier = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'cajero@deboleto.mx']);
        $pending = $this->register($cashier, ['efectivo_contado' => 480, 'diferencia' => -20]);
        $observed = $this->register($cashier, ['efectivo_contado' => 480, 'diferencia' => -20, 'revision_estatus' => CajaApertura::REVIEW_OBSERVED]);
        $approved = $this->register($cashier, ['efectivo_contado' => 500, 'diferencia' => 0, 'revision_estatus' => CajaApertura::REVIEW_APPROVED]);

        foreach ([$pending, $observed] as $register) {
            $this->asCashier($cashier)->get("/boxoffice/caja/cortes/{$register}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('reveal', false)
                    ->where('register.countedCash', 480)
                    ->where('register.difference', null)
                    ->missing('totals.expectedCash')
                    ->where('purchases', [])
                    ->where('totals', []));
        }

        $this->asCashier($cashier)->get("/boxoffice/caja/cortes/{$approved}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('reveal', true)
                ->where('register.difference', 0)
                ->has('totals.expectedCash'));
    }

    public function test_a_supervisor_sees_the_amounts_of_a_pending_cut(): void
    {
        $cashier = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'cajero@deboleto.mx']);
        $supervisor = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'supervisor@deboleto.mx']);
        $register = $this->register($cashier, ['efectivo_contado' => 480, 'diferencia' => -20]);

        $this->actingAs($supervisor, 'boxoffice')
            ->withSession(['backoffice.menu.boxoffice' => [], 'backoffice.menu.admin' => self::REVIEWER_MENU])
            ->get("/boxoffice/caja/cortes/{$register}")
            ->assertInertia(fn (Assert $page) => $page->where('reveal', true)->where('register.difference', -20));
    }

    public function test_the_cashier_lists_only_their_cuts_with_amounts_once_approved(): void
    {
        $cashier = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'cajero@deboleto.mx']);
        $other = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'otro@deboleto.mx']);
        $this->register($cashier, ['efectivo_contado' => 480, 'diferencia' => -20, 'cierre_fecha' => '2026-12-01 20:00:00']);
        $this->register($cashier, [
            'efectivo_contado' => 500, 'diferencia' => 0, 'efectivo_esperado' => 500, 'total_ventas' => 1200,
            'revision_estatus' => CajaApertura::REVIEW_APPROVED, 'cierre_fecha' => '2026-12-02 20:00:00',
        ]);
        $this->register($cashier, ['estatus' => CajaApertura::STATUS_OPEN]);
        $this->register($other);

        $this->asCashier($cashier)->get('/boxoffice/caja/cortes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('BoxOffice/CashRegister/Index')
                ->where('hasOpenRegister', true)
                ->has('cuts.data', 2)
                ->where('cuts.data.0.review.label', 'Visto bueno')
                ->where('cuts.data.0.result', ['sales' => 1200, 'expectedCash' => 500, 'difference' => 0])
                ->where('cuts.data.1.countedCash', 480)
                ->where('cuts.data.1.result', null));
    }

    public function test_the_administrator_lists_the_cuts_of_a_day_and_reviews_them(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        $cashier = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'cajero@deboleto.mx', 'nombre' => 'Luis']);
        $pending = $this->register($cashier, ['apertura_fecha' => '2026-12-03 09:00:00', 'total_efectivo' => 1000, 'total_ventas' => 1500, 'diferencia' => -10]);
        $approved = $this->register($cashier, ['apertura_fecha' => '2026-12-03 15:00:00', 'revision_estatus' => 1, 'revision_pk_usuario' => $admin->pk_usuario]);
        $this->register($cashier, ['apertura_fecha' => '2026-12-02 09:00:00']);

        $this->asAdmin($admin)->get('/dashboard/cortes-caja?desde=2026-12-03&fecha=apertura')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/CashCuts/Index')
                ->has('cuts', 2)
                ->where('summary.pending', 1)
                ->where('summary.sales', 1500)
                ->where('summary.difference', -10)
                ->where('cashiers.0.id', $cashier->pk_usuario));

        $this->asAdmin($admin)->get('/dashboard/cortes-caja?desde=2026-12-03&fecha=apertura&estado=pendiente')
            ->assertInertia(fn (Assert $page) => $page->has('cuts', 1)->where('cuts.0.id', $pending));

        $this->asAdmin($admin)->post("/dashboard/cortes-caja/{$pending}/observacion", ['observacion' => ''])
            ->assertSessionHasErrors('observacion');

        $this->asAdmin($admin)->post("/dashboard/cortes-caja/{$pending}/observacion", ['observacion' => 'Faltan $10 en efectivo'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('cajas_aperturas', [
            'pk_caja_apertura' => $pending, 'revision_estatus' => CajaApertura::REVIEW_OBSERVED,
            'revision_pk_usuario' => $admin->pk_usuario, 'revision_observacion' => 'Faltan $10 en efectivo',
        ]);

        $this->asAdmin($admin)->post("/dashboard/cortes-caja/{$pending}/visto-bueno", ['comentario' => 'Repuso el faltante'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('cajas_aperturas', ['pk_caja_apertura' => $pending, 'revision_estatus' => CajaApertura::REVIEW_APPROVED, 'revision_observacion' => 'Repuso el faltante']);
        $this->assertDatabaseHas('activity_log', ['event' => 'CORTE_VISTO_BUENO', 'causer_id' => $admin->pk_usuario]);

        $this->asAdmin($admin)->get("/dashboard/cortes-caja/{$approved}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/CashCuts/Show')->where('cut.review.label', 'Visto bueno')->where('cut.canReview', true));
    }

    public function test_the_period_filters_by_closing_date_unless_the_opening_date_is_chosen(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        $cashier = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'cajero@deboleto.mx']);
        $overnight = $this->register($cashier, ['apertura_fecha' => '2026-12-02 22:00:00', 'cierre_fecha' => '2026-12-03 01:30:00']);
        $sameDay = $this->register($cashier, ['apertura_fecha' => '2026-12-03 09:00:00', 'cierre_fecha' => '2026-12-03 18:00:00']);
        $closedNextDay = $this->register($cashier, ['apertura_fecha' => '2026-12-03 20:00:00', 'cierre_fecha' => '2026-12-04 00:30:00']);
        $open = $this->register($cashier, ['apertura_fecha' => '2026-12-03 19:00:00', 'cierre_fecha' => null, 'estatus' => CajaApertura::STATUS_OPEN]);

        $this->asAdmin($admin)->get('/dashboard/cortes-caja?desde=2026-12-03')
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.fecha', 'cierre')
                ->where('cuts', fn ($cuts) => collect($cuts)->pluck('id')->sort()->values()->all() === [$overnight, $sameDay])
                ->where('summary.open', 0));

        $this->asAdmin($admin)->get('/dashboard/cortes-caja?desde=2026-12-03&fecha=apertura')
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.fecha', 'apertura')
                ->where('cuts', fn ($cuts) => collect($cuts)->pluck('id')->sort()->values()->all() === [$sameDay, $closedNextDay, $open])
                ->where('summary.open', 1));

        $this->asAdmin($admin)->get('/dashboard/cortes-caja?desde=2026-12-02&hasta=2026-12-04')
            ->assertInertia(fn (Assert $page) => $page->where('cuts.0.id', $closedNextDay)->has('cuts', 3));

        $this->asAdmin($admin)->get('/dashboard/cortes-caja?desde=2026-12-03&fecha=creacion')->assertSessionHasErrors('fecha');
    }

    public function test_open_registers_and_own_cuts_cannot_be_reviewed(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);
        $open = $this->register($admin, ['estatus' => CajaApertura::STATUS_OPEN]);
        $own = $this->register($admin);

        $this->asAdmin($admin)->post("/dashboard/cortes-caja/{$open}/visto-bueno")->assertSessionHasErrors('observacion');
        $this->asAdmin($admin)->post("/dashboard/cortes-caja/{$own}/visto-bueno")->assertSessionHasErrors('observacion');
        $this->assertSame(0, DB::table('cajas_aperturas')->where('revision_estatus', '>', 0)->count());
    }

    public function test_only_administrators_or_users_with_the_privilege_can_review(): void
    {
        $cashier = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'cajero@deboleto.mx']);
        $supervisor = $this->createCustomer(['pk_usuario_tipo' => 2, 'correo' => 'supervisor@deboleto.mx']);
        $register = $this->register($cashier);

        $this->actingAs($cashier, 'admin')->withSession(['backoffice.menu.admin' => []])
            ->get('/dashboard/cortes-caja')
            ->assertForbidden();

        $this->actingAs($supervisor, 'admin')->withSession(['backoffice.menu.admin' => self::REVIEWER_MENU])
            ->post("/dashboard/cortes-caja/{$register}/visto-bueno")
            ->assertSessionHas('success');
        $this->assertDatabaseHas('cajas_aperturas', ['pk_caja_apertura' => $register, 'revision_pk_usuario' => $supervisor->pk_usuario]);
    }

    public function test_administrators_see_the_menu_entry_without_the_privilege(): void
    {
        $admin = $this->createCustomer(['pk_usuario_tipo' => 1, 'correo' => 'admin@deboleto.mx']);

        $this->asAdmin($admin)->get('/dashboard/cortes-caja')
            ->assertInertia(fn (Assert $page) => $page->where('backoffice.menu.0.items.0.url', '/dashboard/cortes-caja'));
    }

    private function asCashier(Usuarios $user): static
    {
        return $this->actingAs($user, 'boxoffice')->withSession(['backoffice.menu.boxoffice' => [], 'backoffice.menu.admin' => []]);
    }

    private function asAdmin(Usuarios $user): static
    {
        return $this->actingAs($user, 'admin')->withSession(['backoffice.menu.admin' => []]);
    }

    private function register(Usuarios $cashier, array $attributes = []): int
    {
        return DB::table('cajas_aperturas')->insertGetId($attributes + [
            'pk_usuario' => $cashier->pk_usuario,
            'estatus' => CajaApertura::STATUS_CLOSED,
            'apertura_fecha' => now(config('boxoffice.timezone'))->toDateTimeString(),
            'cierre_fecha' => now(config('boxoffice.timezone'))->toDateTimeString(),
            'monto_apertura' => 0,
            'efectivo_contado' => 0,
            'diferencia' => 0,
        ]);
    }

    private function createCashRegisterTables(): void
    {
        Schema::create('cajas_aperturas', function (Blueprint $table) {
            $table->increments('pk_caja_apertura');
            $table->integer('pk_usuario');
            $table->string('caja')->nullable();
            $table->integer('estatus');
            $table->dateTime('apertura_fecha');
            $table->decimal('monto_apertura', 14, 2)->default(0);
            $table->string('comentario_apertura')->nullable();
            $table->dateTime('cierre_fecha')->nullable();
            $table->integer('cierre_pk_usuario_autoriza')->nullable();
            foreach (['total_compras', 'total_boletos'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['total_efectivo', 'total_terminal', 'total_transferencia', 'total_ventas', 'efectivo_esperado'] as $column) {
                $table->decimal($column, 14, 2)->default(0);
            }
            $table->decimal('efectivo_contado', 14, 2)->nullable();
            $table->decimal('diferencia', 14, 2)->nullable();
            $table->string('comentario_cierre')->nullable();
            $table->integer('revision_estatus')->default(0);
            $table->integer('revision_pk_usuario')->nullable();
            $table->dateTime('revision_fecha')->nullable();
            $table->string('revision_observacion', 1000)->nullable();
            $table->string('respuesta_cajero', 1000)->nullable();
            $table->dateTime('respuesta_fecha')->nullable();
            $table->integer('creacion_pk_usuario')->nullable();
            $table->dateTime('creacion_fecha')->nullable();
            $table->integer('modificacion_pk_usuario')->nullable();
            $table->dateTime('modificacion_fecha')->nullable();
            $table->boolean('eliminado')->default(0);
        });

        Schema::create('cajas_aperturas_compras', function (Blueprint $table) {
            $table->increments('pk_caja_apertura_compra');
            $table->integer('pk_caja_apertura');
            $table->integer('pk_evento_compra');
            $table->integer('creacion_pk_usuario')->nullable();
            $table->dateTime('creacion_fecha')->nullable();
        });
    }
}
