<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeUpcomingEventsTest extends TestCase
{
    public function test_upcoming_events_go_from_the_nearest_date_to_the_farthest(): void
    {
        $this->withoutVite();

        $event = fn (int $id, ?string $date) => [
            'id' => $id,
            'evento' => "Evento {$id}",
            'imagen' => "e{$id}.jpeg",
            'url' => "evento-{$id}",
            'fecha_proxima' => $date,
        ];

        $values = [
            'eventos_activos_app' => json_encode([
                $event(9, '2027-02-14T20:00:00'),
                $event(3, null),
                $event(7, '2026-12-05T18:00:00'),
                $event(8, '2026-12-05T21:00:00'),
                $event(5, ''),
                $event(4, '2027-01-10T19:00:00'),
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('upcomingEvents', fn ($events) => collect($events)->pluck('id')->all() === [7, 8, 4, 9, 5, 3])
        );
    }
}
