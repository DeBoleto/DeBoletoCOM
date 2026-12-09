<?php

namespace Tests;

use App\Modules\Checkout\Support\RedisSeatLocks;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\InMemorySeatLocks;

abstract class TestCase extends BaseTestCase
{
    protected InMemorySeatLocks $seatLocks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seatLocks = new InMemorySeatLocks;
        $this->app->instance(RedisSeatLocks::class, $this->seatLocks);
    }
}
