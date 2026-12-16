<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeTopSellingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_home_shows_the_ten_best_sellers_of_yesterday_in_order(): void
    {
        $events = array_map(fn (int $id) => $this->event($id, $id <= 12 ? 13 - $id : null), range(1, 15));
        $events[] = $this->event(16, 0);
        $this->catalog($events);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('popularAreTopSelling', true)
            ->where('popularEvents', fn ($popular) => collect($popular)->pluck('id')->all() === [12, 11, 10, 9, 8, 7, 6, 5, 4, 3])
        );
    }

    public function test_without_a_ranking_the_home_keeps_the_popular_events(): void
    {
        $this->catalog(array_map(fn (int $id) => $this->event($id, null), range(1, 14)));

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('popularAreTopSelling', false)
            ->where('popularEvents', fn ($popular) => collect($popular)->pluck('id')->all() === [7, 8, 9, 10, 11, 12])
        );
    }

    public function test_view_all_lists_the_best_sellers_first(): void
    {
        $this->catalog([
            $this->event(1, null, '2026-12-20T20:00:00'),
            $this->event(2, 2, '2027-01-10T20:00:00'),
            $this->event(3, null, '2026-12-18T20:00:00'),
            $this->event(4, 1, '2027-02-01T20:00:00'),
        ]);

        $this->get('/buscar?filtro=populares')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('listing.name', 'Eventos Populares')
            ->where('events', fn ($events) => collect($events)->pluck('id')->all() === [4, 2, 3, 1])
        );
    }

    private function event(int $id, ?int $rank, string $date = '2027-01-01T20:00:00'): array
    {
        return [
            'id' => $id,
            'evento' => "Evento {$id}",
            'imagen' => "e{$id}.jpeg",
            'url' => "evento-{$id}",
            'fecha_proxima' => $date,
            'orden_recaudacion' => $rank,
        ];
    }

    private function catalog(array $events): void
    {
        $values = ['eventos_activos_app' => json_encode($events)];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);
    }
}
