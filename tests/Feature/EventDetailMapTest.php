<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EventDetailMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_valid_coordinates_reach_the_map(): void
    {
        $this->detail(['latitud' => '17.9951', 'longitud' => -92.94]);

        $this->get('/evento/feria-merida')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('event.latitude', 17.9951)
            ->where('event.longitude', -92.94)
        );
    }

    public function test_missing_zero_or_invalid_coordinates_hide_the_map(): void
    {
        foreach ([[], ['latitud' => null, 'longitud' => null], ['latitud' => 0, 'longitud' => 0], ['latitud' => '95', 'longitud' => '-92'], ['latitud' => 'x', 'longitud' => '-92']] as $coordinates) {
            $this->detail($coordinates);

            $this->get('/evento/feria-merida')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('event.latitude', null)
                ->where('event.longitude', null)
                ->where('event.venueName', 'Foro GNP')
            );
        }
    }

    public function test_promotions_are_not_listed_twice(): void
    {
        $this->detail(['promocion_text' => '25%', 'promociones' => ['General: 25%']]);

        $this->get('/evento/feria-merida')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('event.promotions', ['General: 25%'])
        );
    }

    private function detail(array $coordinates): void
    {
        $values = [
            'detalle_evento:feria-merida' => json_encode([
                'id' => 50, 'nombre' => 'Feria Mérida', 'descripcion' => '', 'comentarios' => '', 'imagen' => 'feria.jpeg',
                'tiene_promocion' => false, 'ventaWeb' => true, 'lugar' => 'Foro GNP', 'ciudad' => 'Mérida', 'estado' => 'Yucatán',
                'apertura_venta_web' => null, 'funciones' => [['id' => 7, 'fecha' => '2027-02-10T20:00:00']], 'zonas' => [],
            ] + $coordinates),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);
    }
}
