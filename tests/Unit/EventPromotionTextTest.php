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

    public function test_the_detail_does_not_repeat_the_summary_already_in_the_list(): void
    {
        $this->assertSame(['General: 25%'], EventPromotions::detailList('25%', ['General: 25%']));
        $this->assertSame(['VIP: 2x1'], EventPromotions::detailList('2x1', ['VIP: 2x1']));
        $this->assertSame(['General: 4x2', 'Palco: 4x2'], EventPromotions::detailList('43x42', ['General: 43x42', 'Palco: 43X42']));
    }

    public function test_the_detail_keeps_a_summary_that_is_not_in_the_list(): void
    {
        $this->assertSame(['2 por $1,000'], EventPromotions::detailList('2 por $1,000', []));
        $this->assertSame(['2 por $1,000', 'VIP: 2x1'], EventPromotions::detailList('2 por $1,000', ['VIP: 2x1']));
        $this->assertSame(['General: 25%', 'VIP: 2x1'], EventPromotions::detailList('', ['General: 25%', '', 'VIP: 2x1', 'VIP: 2x1']));
    }
}
