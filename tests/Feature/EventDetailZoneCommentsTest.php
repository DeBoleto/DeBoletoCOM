<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class EventDetailZoneCommentsTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_each_zone_shows_its_comment_from_the_detail(): void
    {
        $this->detail([
            $this->zone(1, 'VIP', ['comentario' => "  Incluye mesa\nAcceso preferente  "]),
            $this->zone(2, 'General', ['comentario' => '']),
        ]);

        $this->get('/evento/feria-merida')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('event.zones.0.comment', "Incluye mesa\nAcceso preferente")
            ->where('event.zones.1.comment', null)
        );
    }

    public function test_without_the_comment_in_the_detail_it_comes_from_mysql(): void
    {
        $this->createLegacyCheckoutTables();
        DB::table('eventos_localidades')->insert([
            ['pk_evento_localidad' => 1, 'pk_evento' => 50, 'evento_localidad' => 'VIP', 'descripcion' => 'Solo mayores de 18'],
            ['pk_evento_localidad' => 2, 'pk_evento' => 50, 'evento_localidad' => 'General', 'descripcion' => null],
        ]);
        $this->detail([$this->zone(1, 'VIP'), $this->zone(2, 'General')]);

        $this->get('/evento/feria-merida')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('event.zones.0.comment', 'Solo mayores de 18')
            ->where('event.zones.1.comment', null)
        );
    }

    private function zone(int $id, string $name, array $extra = []): array
    {
        return ['id' => $id, 'nombre' => $name, 'precio_original' => 500, 'precio_descuento' => 500, 'tiene_promocion' => false] + $extra;
    }

    private function detail(array $zones): void
    {
        $values = [
            'detalle_evento:feria-merida' => json_encode([
                'id' => 50, 'nombre' => 'Feria Mérida', 'descripcion' => '', 'comentarios' => '', 'imagen' => 'feria.jpeg',
                'tiene_promocion' => false, 'ventaWeb' => true, 'lugar' => 'Foro GNP', 'ciudad' => 'Mérida', 'estado' => 'Yucatán',
                'apertura_venta_web' => null, 'funciones' => [['id' => 7, 'fecha' => '2027-02-10T20:00:00']], 'zonas' => $zones,
            ]),
        ];
        Redis::shouldReceive('get')->andReturnUsing(fn ($key) => $values[$key] ?? null);
    }
}
