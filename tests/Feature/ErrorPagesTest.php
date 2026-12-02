<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
        Route::middleware('web')->get('/_prueba/falla', fn () => throw new RuntimeException('falla'));
        Route::middleware('web')->get('/_prueba/prohibido', fn () => abort(403));
    }

    public function test_missing_pages_show_the_404_page(): void
    {
        $this->get('/esta-pagina-no-existe')
            ->assertNotFound()
            ->assertSee('No encontramos esta página')
            ->assertSee('Buscar eventos');
    }

    public function test_forbidden_pages_show_the_403_page(): void
    {
        $this->get('/_prueba/prohibido')
            ->assertForbidden()
            ->assertSee('No tienes acceso a esta página')
            ->assertSee('#f59e0b', false);

        $this->get('/_prueba/prohibido', ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/_prueba/prohibido'));
    }

    public function test_server_errors_show_the_500_page_without_details(): void
    {
        $this->get('/_prueba/falla')
            ->assertStatus(500)
            ->assertSee('No pudimos cargar esta página')
            ->assertDontSee('RuntimeException');
    }

    public function test_inertia_visits_reload_to_show_the_error_page(): void
    {
        $this->get('/esta-pagina-no-existe', ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/esta-pagina-no-existe'));
    }
}
