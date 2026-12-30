<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Las fotos de "vista del escenario" las guarda deboletoadmin directo en
 * public/images/escenarios/vistas (VISTAS_DIR), como las convocatorias.
 */
class StageViewsUrlPropTest extends TestCase
{
    public function test_shares_the_public_folder_of_stage_views(): void
    {
        config(['app.stage_views_url' => 'https://deboleto.test/images/escenarios/vistas/']);

        $shared = app(HandleInertiaRequests::class)->share(Request::create('/'));

        $this->assertSame('https://deboleto.test/images/escenarios/vistas/', $shared['stageViewsUrl']);
    }

    public function test_default_folder_follows_deboleto_url(): void
    {
        $this->assertStringEndsWith('/images/escenarios/vistas/', config('app.stage_views_url'));
    }
}
