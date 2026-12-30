<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

class FormatMapperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->markTestSkipped('Mapeador de DeBoletoCOM desactivado: rutas comentadas en routes/modules/dashboard.php.');
    }

    public function test_mapper_routes_require_admin_login(): void
    {
        $this->get('/dashboard/escenarios/5/formatos/nuevo/mapeador')->assertRedirect('/dashboard/login');
        $this->get('/dashboard/escenarios/5/formatos/7/mapeador')->assertRedirect('/dashboard/login');
        $this->post('/dashboard/escenarios/5/formatos/mapeador', ['nombre' => 'A', 'xml' => '<stage/>'])->assertRedirect('/dashboard/login');
        $this->put('/dashboard/escenarios/5/formatos/7/mapeador', ['nombre' => 'A', 'xml' => '<stage/>'])->assertRedirect('/dashboard/login');
    }

    public function test_mapper_routes_are_named(): void
    {
        $this->assertSame(url('/dashboard/escenarios/5/formatos/7/mapeador'), route('admin.venues.formats.mapper', ['escenario' => 5, 'formato' => 7]));
        $this->assertSame(url('/dashboard/escenarios/5/formatos/nuevo/mapeador'), route('admin.venues.formats.mapper.create', 5));
    }
}
