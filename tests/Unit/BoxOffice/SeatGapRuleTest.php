<?php

namespace Tests\Unit\BoxOffice;

use App\Modules\BoxOffice\Services\Checkout\SaleCatalog;
use App\Modules\BoxOffice\Services\Checkout\SeatGapRule;
use App\Modules\Events\Models\EventosLocalidades;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class SeatGapRuleTest extends TestCase
{
    public function test_a_single_seat_cannot_leave_the_row_edge_seat_alone(): void
    {
        $this->assertGap(
            $this->horizontal('A', ['A1', 'A2', 'A3', 'A4', 'A5']),
            ['A2'],
            'quedó libre el asiento A1 de la fila A a la orilla',
        );
    }

    public function test_a_single_seat_at_the_edge_or_away_from_it_is_allowed(): void
    {
        $section = $this->horizontal('A', ['A1', 'A2', 'A3', 'A4', 'A5']);

        $this->assertNoGap($section, ['A1']);
        $this->assertNoGap($section, ['A3']);
    }

    public function test_a_single_seat_cannot_leave_one_free_next_to_a_sold_seat(): void
    {
        $this->assertGap(
            $this->horizontal('A', ['A1', 'A2', 'A3', 'A4', 'A5']),
            ['A3'],
            'quedó libre el asiento A4 de la fila A entre los asientos elegidos y uno ocupado',
            sold: ['A5'],
        );
    }

    public function test_vertical_rows_are_checked_top_to_bottom(): void
    {
        $section = $this->vertical('P', ['P1', 'P2', 'P3', 'P4', 'P5']);

        $this->assertGap($section, ['P2'], 'quedó libre el asiento P1 de la fila P a la orilla');
        $this->assertGap($section, ['P1', 'P3'], 'quedó libre el asiento P2 de la fila P entre dos de los asientos elegidos');
        $this->assertGap($section, ['P3'], 'quedó libre el asiento P4 de la fila P entre los asientos elegidos y uno ocupado', held: ['P5']);
        $this->assertNoGap($section, ['P1', 'P2']);
        $this->assertNoGap($section, ['P3']);
    }

    public function test_vertical_rows_in_different_columns_are_separate(): void
    {
        $section = ['capacity' => null, 'rows' => [
            ...$this->vertical('P', ['P1', 'P2', 'P3'])['rows'],
            ...$this->vertical('P', ['P4', 'P5', 'P6'], x: 25)['rows'],
        ]];

        $this->assertNoGap($section, ['P3', 'P4']);
        $this->assertGap($section, ['P5'], 'quedó libre el asiento P4 de la fila P a la orilla');
    }

    private function horizontal(string $fila, array $ids): array
    {
        $seats = array_map(fn ($id, $i) => ['id' => $id, 'x' => 3 + $i, 'y' => 4, 'selectable' => true], $ids, array_keys($ids));

        return ['capacity' => null, 'rows' => [['y' => 4, 'fila' => $fila, 'orientation' => 'horizontal', 'seats' => $seats]]];
    }

    private function vertical(string $fila, array $ids, int $x = 20): array
    {
        $rows = array_map(fn ($id, $i) => [
            'y' => 3 + $i,
            'fila' => $fila,
            'orientation' => 'vertical',
            'seats' => [['id' => $id, 'x' => $x, 'y' => 3 + $i, 'selectable' => true]],
        ], $ids, array_keys($ids));

        return ['capacity' => null, 'rows' => $rows];
    }

    private function assertGap(array $section, array $chosen, string $message, array $sold = [], array $held = []): void
    {
        try {
            $this->check($section, $chosen, $sold, $held);
            $this->fail('Se esperaba un asiento huérfano con '.implode(', ', $chosen).'.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->errors()['asientos'][0]);
        }
    }

    private function assertNoGap(array $section, array $chosen): void
    {
        $this->check($section, $chosen);
        $this->addToAssertionCount(1);
    }

    private function check(array $section, array $chosen, array $sold = [], array $held = []): void
    {
        $catalog = Mockery::mock(SaleCatalog::class);
        $catalog->shouldReceive('seatStatuses')->andReturn(array_fill_keys($sold, 'vendido'));

        $locality = new EventosLocalidades;
        $locality->pk_evento_localidad = 7;

        (new SeatGapRule($catalog))->ensure(10, 20, ['locality' => $locality, 'section' => $section, 'seats' => $chosen], $held);
    }
}
