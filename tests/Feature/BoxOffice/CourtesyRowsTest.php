<?php

namespace Tests\Feature\BoxOffice;

use App\Modules\BoxOffice\Services\Checkout\SaleCatalog;
use App\Modules\Events\Models\Views\EventoVista;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

/**
 * Filas que el mapeador marca como solo para cortesías (row@courtesy="true"):
 * solo las ve el panel de cortesías; la web y la taquilla no las reciben.
 */
class CourtesyRowsTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();

        DB::table('view_eventos')->where('pk_evento', 10)->update(['escenario_xml' => str_replace(
            '</rows>',
            '<row y="11" fila="B" courtesy="true"><seat seat_id="B1" x="10"/><seat seat_id="B2" x="20"/></row></rows>',
            $this->stageXml(),
        )]);
    }

    private function filas(?string $routeName): array
    {
        if ($routeName !== null) {
            $request = Request::create('/');
            $route = (new Route('GET', '/', fn () => null))->name($routeName);
            $request->setRouteResolver(fn () => $route);
            $this->app->instance('request', $request);
        }

        $catalog = $this->app->make(SaleCatalog::class);
        $stage = $catalog->stage(EventoVista::query()->findOrFail(10), $catalog->localities(10));

        return array_column($stage['sections'][0]['rows'], 'fila');
    }

    public function test_sale_and_web_do_not_get_courtesy_rows(): void
    {
        $this->assertSame(['A'], $this->filas(null));
        $this->assertSame(['A'], $this->filas('boxoffice.checkout.stage'));
        $this->assertSame(['A'], $this->filas('checkout.seats.stage'));
        $this->assertSame(['A'], $this->filas('boxoffice.tickets-change.stage'));
    }

    public function test_courtesy_panel_gets_every_row(): void
    {
        $this->assertSame(['A', 'B'], $this->filas('boxoffice.courtesies.create.stage'));
        $this->assertSame(['A', 'B'], $this->filas('admin.events.courtesies.selection'));
    }
}
