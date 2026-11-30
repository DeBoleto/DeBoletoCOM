<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeCategoriesTest extends TestCase
{
    public function test_home_lists_categories_with_events_and_their_icon(): void
    {
        $this->withoutVite();

        $event = fn (int $id) => ['id' => $id, 'evento' => "Evento {$id}", 'imagen' => 'a.jpg', 'url' => "evento-{$id}"];

        $values = [
            'eventos_por_categoria' => json_encode([
                'CONCIERTOS' => [$event(1), $event(2)],
                'TEATRO' => [$event(3)],
                'VACÍA' => [],
            ]),
            'categorias_unicas' => json_encode([
                ['nombre' => 'CONCIERTOS', 'url' => 'conciertos', 'ids' => [1, 7], 'icono' => 'mic-vocal'],
                ['nombre' => 'TEATRO', 'url' => 'teatro', 'ids' => [2]],
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->has('categories', 2)
            ->where('categories.0.name', 'CONCIERTOS')
            ->where('categories.0.slug', 'conciertos')
            ->where('categories.0.count', 2)
            ->where('categories.0.icon', 'mic-vocal')
            ->where('categories.1.name', 'TEATRO')
            ->where('categories.1.icon', '')
        );
    }
}
