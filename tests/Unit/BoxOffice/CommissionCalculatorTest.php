<?php

namespace Tests\Unit\BoxOffice;

use App\Modules\BoxOffice\Services\Checkout\CommissionCalculator;
use App\Modules\Events\Enums\CommissionType;
use Tests\TestCase;

class CommissionCalculatorTest extends TestCase
{
    private CommissionCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new CommissionCalculator;
    }

    public function test_free_tickets_have_no_fees(): void
    {
        $fees = $this->calculator->calculate(CommissionType::Fixed, 0, 30, 3, card: false);

        $this->assertSame(['service' => 0.0, 'payment' => 0.0], $fees);
    }

    public function test_fixed_commission_in_cash_has_no_vat_on_bank_fee(): void
    {
        $fees = $this->calculator->calculate(CommissionType::Fixed, 500, 30, 1, card: false);

        $this->assertEqualsWithDelta(30.0, $fees['service'], 0.001);
        $this->assertEqualsWithDelta(5.3, $fees['payment'], 0.001);
    }

    public function test_fixed_commission_with_card_adds_gateway_fee_and_vat(): void
    {
        $fees = $this->calculator->calculate(CommissionType::Fixed, 400, 30, 3, card: true);

        $bank = (400 + 30) * 0.03;

        $this->assertEqualsWithDelta(30.0, $fees['service'], 0.001);
        $this->assertEqualsWithDelta($bank + ($bank + 2.5) * 0.16 + 2.5, $fees['payment'], 0.001);
    }

    public function test_card_keeps_the_cash_service_fee_on_discounted_tickets(): void
    {
        $cash = $this->calculator->calculate(CommissionType::Fixed, 350, 60, 0, card: false);
        $card = $this->calculator->calculate(CommissionType::Fixed, 350, 60, 3.5, card: true);

        $this->assertEqualsWithDelta(60.0, $card['service'], 0.001);
        $this->assertSame($cash['service'], $card['service']);
        $this->assertGreaterThan($cash['service'] + $cash['payment'], $card['service'] + $card['payment']);
    }

    public function test_percentage_commission_with_card_adds_gateway_fee_and_vat(): void
    {
        $fees = $this->calculator->calculate(CommissionType::Percentage, 200, 10, 3, card: true);

        $this->assertEqualsWithDelta(20.0, $fees['service'], 0.001);
        $this->assertEqualsWithDelta(6.0 + (6.0 + 2.5) * 0.16 + 2.5, $fees['payment'], 0.001);
    }

    public function test_percentage_commission_in_cash_is_only_the_rate(): void
    {
        $fees = $this->calculator->calculate(CommissionType::Percentage, 200, 10, 3, card: false);

        $this->assertEqualsWithDelta(20.0, $fees['service'], 0.001);
        $this->assertEqualsWithDelta(6.0, $fees['payment'], 0.001);
    }

    public function test_ten_percent_service_fee_rule(): void
    {
        $fees = $this->calculator->calculate(CommissionType::Fixed, 300, 20, 3, card: false, tenPercentServiceFee: true);

        $this->assertEqualsWithDelta(20.0, $fees['service'], 0.001);
        $this->assertEqualsWithDelta(32.0, $fees['payment'], 0.001);
    }

    public function test_no_card_fee_types(): void
    {
        $this->assertEqualsWithDelta(15.0, $this->calculator->calculate(CommissionType::PercentageNoCardFee, 150, 10, 3, card: true)['service'], 0.001);
        $this->assertSame(0.0, $this->calculator->calculate(CommissionType::FixedNoCardFee, 150, 12, 3, card: true)['payment']);
    }
}
