<?php

namespace Tests\Unit;

use App\Modules\Events\Support\SaleOpening;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class SaleOpeningTest extends TestCase
{
    public function test_pending_sale_shows_the_date_in_words_in_mexico_time(): void
    {
        // 9:00 AM en México (UTC-6) = 15:00 UTC.
        $now = CarbonImmutable::parse('2026-06-10 15:00:00', 'UTC');

        $this->assertSame(
            ['label' => 'Miércoles 10 de junio a las 10:00 AM', 'secondsLeft' => 3600],
            SaleOpening::pending('2026-06-10 10:00:00', $now),
        );
        $this->assertSame('Martes 1 de diciembre a las 06:30 PM', SaleOpening::pending('2026-12-01T18:30:00', $now)['label']);
    }

    public function test_open_sale_or_no_date_is_not_pending(): void
    {
        $now = CarbonImmutable::parse('2026-06-10 16:00:00', 'UTC'); // 10:00 AM en México

        $this->assertNull(SaleOpening::pending('2026-06-10 10:00:00', $now));
        $this->assertNull(SaleOpening::pending('2026-06-01 10:00:00', $now));
        $this->assertNull(SaleOpening::pending(null, $now));
        $this->assertNull(SaleOpening::pending('', $now));
        $this->assertNull(SaleOpening::pending('0000-00-00 00:00:00', $now));
        $this->assertNull(SaleOpening::pending('no es fecha', $now));
    }
}
