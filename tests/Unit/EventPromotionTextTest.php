<?php

namespace Tests\Unit;

use App\Modules\Events\Support\EventPromotions;
use Tests\TestCase;

class EventPromotionTextTest extends TestCase
{
    public function test_the_four_for_two_code_reads_as_4x2(): void
    {
        $this->assertSame('4x2', EventPromotions::normalizeText('43x42'));
        $this->assertSame('General: 4x2', EventPromotions::normalizeText('General: 43X42'));
        $this->assertSame('4x2', EventPromotions::nxmLabel(42));
    }

    public function test_other_promotions_keep_their_text(): void
    {
        $this->assertSame('2x1', EventPromotions::normalizeText(' 2x1 '));
        $this->assertSame('143x142', EventPromotions::normalizeText('143x142'));
        $this->assertSame('3x2', EventPromotions::nxmLabel(2));
    }
}
