<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SearchListingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $event = fn (int $id, string $next, ?string $promotion = null) => [
            'id' => $id,
            'evento' => "Evento {$id}",
            'imagen' => "e{$id}.jpeg",
            'url' => "evento-{$id}",
            'fecha' => '10 DIC',
            'fecha_proxima' => $next,
            'ciudad' => 'Villahermosa',
            'estado' => 'Tabasco',
            'escenario' => 'Recinto',
            'desde' => 100,
            'promocion_text' => $promotion,
        ];

        $values = [
            'eventos_activos_app' => json_encode([
                $event(1, '2027-01-10T19:00:00', '2x1'),
                $event(2, '2026-12-05T18:00:00'),
                $event(3, '2026-12-20T20:00:00', '43x42'),
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);
    }

    public function test_upcoming_listing_shows_every_active_event_from_the_nearest_date(): void
    {
        $this->get('/buscar?filtro=proximos')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('CategorySearch')
            ->where('listing.name', 'Próximos Eventos')
            ->where('category', null)
            ->where('events', fn ($events) => collect($events)->pluck('id')->all() === [2, 3, 1])
        );
    }

    public function test_popular_listing_shows_every_active_event(): void
    {
        $this->get('/buscar?filtro=populares')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('listing.name', 'Eventos Populares')
            ->has('events', 3)
        );
    }

    public function test_promotions_listing_shows_only_events_with_a_promotion(): void
    {
        $this->get('/buscar?filtro=promociones')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('listing.name', 'Promociones')
            ->where('events', fn ($events) => collect($events)->pluck('id')->all() === [3, 1])
            ->where('events.0.promotion', '4x2')
        );
    }

    public function test_unknown_listing_is_not_found(): void
    {
        $this->get('/buscar?filtro=otro')->assertNotFound();
    }
}
