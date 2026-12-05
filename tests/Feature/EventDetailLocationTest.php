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
            ->where('event.venue', '')
        );
    }

    public function test_the_venue_name_comes_from_the_active_events_list(): void
    {
        $this->withoutVite();

        $values = [
            'detalle_evento:feria-merida' => json_encode([
                'id' => 50, 'nombre' => 'Feria Mérida', 'descripcion' => '', 'comentarios' => '', 'imagen' => 'feria.jpeg',
                'tiene_promocion' => false, 'ventaWeb' => true, 'lugar' => 'Recinto Ferial Xmatkuil', 'ciudad' => 'Mérida', 'estado' => 'Yucatán',
                'funciones' => [['id' => 7, 'fecha' => '2027-02-10T20:00:00']], 'zonas' => [],
            ]),
            'eventos_activos_app' => json_encode([
                ['id' => 50, 'evento' => 'Feria Mérida', 'url' => 'feria-merida', 'escenario' => 'Foro GNP', 'ciudad' => 'Mérida', 'estado' => 'Yucatán'],
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);

        $this->get('/evento/feria-merida')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('event.venue', 'Foro GNP')
            ->where('event.venueName', 'Recinto Ferial Xmatkuil')
        );
    }
}
