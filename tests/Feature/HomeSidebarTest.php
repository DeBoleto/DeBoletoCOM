<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeSidebarTest extends TestCase
{
    public function test_home_sidebar_only_lists_events_with_a_sidebar_image(): void
    {
        $this->withoutVite();

        $event = fn (int $id, $imagen) => [
            'id' => $id,
            'evento' => "Evento {$id}",
            'imagen' => $imagen,
            'desde' => 100,
            'ciudad' => 'Villahermosa',
            'estado' => 'Tabasco',
            'url' => "evento-{$id}",
        ];

        $values = [
            'eventos_sidebar_app' => json_encode([
                $event(1, 'slide1.jpeg'),
                $event(2, ''),
                $event(3, null),
                $event(4, '   '),
                $event(5, 'slide5.jpeg'),
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->has('sidebarEvents', 2)
            ->where('sidebarEvents.0.id', 1)
            ->where('sidebarEvents.1.id', 5)
            ->has('banners', 2)
            ->where('banners.0.url', '/evento/evento-1')
            ->where('banners.1.url', '/evento/evento-5')
        );
    }

    public function test_nearby_events_carry_their_next_date_and_venue_coordinates(): void
    {
        $this->withoutVite();

        $values = [
            'eventos_sidebar_app' => json_encode([[
                'id' => 1, 'evento' => 'Con datos', 'imagen' => 'slide1.jpeg', 'ciudad' => 'Villahermosa',
                'estado' => 'Tabasco', 'url' => 'con-datos', 'fecha_proxima' => '2026-12-12T20:00:00',
                'latitud' => 17.98, 'longitud' => -92.93,
            ]]),
            // Listado escrito antes de que deboletoadmin agregara estos campos.
            'eventos_activos_app' => json_encode([[
                'id' => 2, 'evento' => 'Sin datos', 'imagen' => 'a.jpeg', 'ciudad' => 'Mérida',
                'estado' => 'Yucatán', 'url' => 'sin-datos', 'latitud' => null,
            ]]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sidebarEvents.0.startsAt', '2026-12-12T20:00:00')
            ->where('sidebarEvents.0.latitude', 17.98)
            ->where('sidebarEvents.0.longitude', -92.93)
            ->where('activosEvents.0.startsAt', null)
            ->where('activosEvents.0.latitude', null)
            ->where('activosEvents.0.longitude', null)
        );
    }

    public function test_the_sidebar_and_nearby_events_carry_their_priority(): void
    {
        $this->withoutVite();

        $values = [
            'eventos_sidebar_app' => json_encode([
                ['id' => 1, 'evento' => 'Uno', 'imagen' => 's1.jpeg', 'url' => 'uno', 'prioridad' => 3],
                ['id' => 2, 'evento' => 'Dos', 'imagen' => 's2.jpeg', 'url' => 'dos'],
            ]),
            'eventos_activos_app' => json_encode([
                ['id' => 1, 'evento' => 'Uno', 'imagen' => 'e1.jpeg', 'url' => 'uno', 'prioridad' => 1],
                ['id' => 2, 'evento' => 'Dos', 'imagen' => 'e2.jpeg', 'url' => 'dos', 'prioridad' => 'x'],
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('banners.0.priority', 3)
            ->where('banners.1.priority', 2)
            ->where('sidebarEvents.0.priority', 3)
            ->where('activosEvents.0.priority', 1)
            ->where('activosEvents.1.priority', 2)
        );
    }

    public function test_banners_show_the_active_promotion_of_their_event(): void
    {
        $this->withoutVite();

        $values = [
            'eventos_sidebar_app' => json_encode([
                ['id' => 1, 'evento' => 'Uno', 'imagen' => 's1.jpeg', 'url' => 'uno'],
                ['id' => 2, 'evento' => 'Dos', 'imagen' => 's2.jpeg', 'url' => 'dos'],
            ]),
            'eventos_activos_app' => json_encode([
                ['id' => 1, 'evento' => 'Uno', 'imagen' => 'e1.jpeg', 'url' => 'uno', 'promocion_text' => '2x1'],
                ['id' => 2, 'evento' => 'Dos', 'imagen' => 'e2.jpeg', 'url' => 'dos', 'promocion_text' => ''],
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('banners.0.promotion', '2x1')
            ->where('banners.1.promotion', null)
        );
    }
}
