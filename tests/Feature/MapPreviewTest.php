<?php

namespace Tests\Feature;

use App\Http\Controllers\MapPreviewController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MapPreviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('escenarios', function (Blueprint $table) {
            $table->integer('pk_escenario')->primary();
            $table->string('escenario');
        });
        Schema::create('escenarios_formatos', function (Blueprint $table) {
            $table->integer('pk_escenario_formato')->primary();
            $table->integer('pk_escenario');
            $table->string('escenario_formato');
            $table->text('escenario_xml');
            $table->boolean('eliminado')->default(0);
        });

        DB::table('escenarios')->insert(['pk_escenario' => 3, 'escenario' => 'Auditorio Municipal']);
        DB::table('escenarios_formatos')->insert([
            'pk_escenario_formato' => 7,
            'pk_escenario' => 3,
            'escenario_formato' => 'Teatro',
            'escenario_xml' => '<stage><localities><locality locality_id="1" name="VIP" /></localities><sections>'
                .'<section name="VIP" section_id="VIP" locality_id="1"><rows><row y="3" fila="A" orientation="horizontal"><seat seat_id="A1" x="3" /></row></rows></section>'
                .'<section name="PALCO" section_id="PALCO" capacity="20" />'
                .'</sections></stage>',
        ]);

        config(['services.map_preview.secret' => 'secreto']);
    }

    private function url(int $formato, int $expires): string
    {
        return "/mapa/vista-previa/{$formato}?expires={$expires}&signature=".MapPreviewController::signature($formato, $expires);
    }

    public function test_renders_the_map_of_a_format_with_a_valid_signature(): void
    {
        $this->get($this->url(7, now()->addMinutes(5)->timestamp))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('MapPreview')
                ->where('name', 'Teatro')
                ->where('venue', 'Auditorio Municipal')
                ->where('localities.1', 'VIP')
                ->has('stage.sections', 2)
                ->where('stage.sections.1.localityId', ''));
    }

    public function test_rejects_a_wrong_or_expired_signature(): void
    {
        $expires = now()->addMinutes(5)->timestamp;

        $this->get("/mapa/vista-previa/7?expires={$expires}&signature=otra")->assertForbidden();
        $this->get($this->url(7, now()->subMinute()->timestamp))->assertForbidden();
        $this->get(str_replace('vista-previa/7', 'vista-previa/8', $this->url(7, $expires)))->assertForbidden();
    }

    public function test_without_a_secret_only_works_locally(): void
    {
        config(['services.map_preview.secret' => '']);

        $this->get('/mapa/vista-previa/7')->assertForbidden();

        $this->app['env'] = 'local';
        $this->get('/mapa/vista-previa/7')->assertOk();
    }
}
