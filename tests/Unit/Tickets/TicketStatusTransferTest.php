<?php

namespace Tests\Unit\Tickets;

use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Tickets\Enums\TicketStatus;
use PHPUnit\Framework\TestCase;

class TicketStatusTransferTest extends TestCase
{
    public function test_a_transferred_ticket_no_longer_takes_its_seat(): void
    {
        $this->assertSame(8, TicketStatus::Transferred->value);
        $this->assertFalse(TicketStatus::Transferred->isTaken());
    }

    public function test_a_purchase_can_be_transferred(): void
    {
        $this->assertSame(6, PurchaseStatus::Transferred->value);
        $this->assertFalse(PurchaseStatus::Transferred->isPending());
    }
}
