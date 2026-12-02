<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EventDetailLocationTest extends TestCase
{
    public function test_the_event_location_comes_from_the_venue_in_redis(): void
    {
        $this->withoutVite();

        $values = [
            'detalle_evento:feria-merida' => json_encode([
                'id' => 50,
                'nombre' => 'Feria Mérida',
                'descripcion' => '',
                'comentarios' => '',
                'imagen' => 'feria.jpeg',
                'tiene_promocion' => false,
                'ventaWeb' => true,
                'lugar' => 'Foro GNP',
                'ciudad' => 'Mérida',
                'estado' => 'Yucatán',
                'funciones' => [['id' => 7, 'fecha' => '2027-02-10T20:00:00']],
                'zonas' => [],
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);

        $this->get('/evento/feria-merida')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('EventDetail')
            ->where('event.venueName', 'Foro GNP')
            ->where('event.city', 'Mérida')
            ->where('event.state', 'Yucatán')
        );
    }
}
