<?php

namespace Tests\Feature;

use App\Support\LaunchIntro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LaunchIntroTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'launch.intro.starts_at' => '2026-11-30 00:00:00',
            'launch.intro.ends_at' => '2026-12-01 23:59:59',
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_it_is_active_only_during_the_launch_days_in_mexico_time(): void
    {
        $mexico = fn (string $time) => CarbonImmutable::parse($time, 'America/Mexico_City');

        $this->assertFalse(LaunchIntro::active($mexico('2026-11-29 23:59:59')));
        $this->assertTrue(LaunchIntro::active($mexico('2026-11-30 00:00:00')));
        $this->assertTrue(LaunchIntro::active($mexico('2026-12-01 23:59:59')));
        $this->assertFalse(LaunchIntro::active($mexico('2026-12-02 00:00:00')));

        $this->assertTrue(LaunchIntro::active(CarbonImmutable::parse('2026-12-02 05:00:00', 'UTC')));
        $this->assertFalse(LaunchIntro::active(CarbonImmutable::parse('2026-12-02 06:00:00', 'UTC')));
    }

    public function test_it_is_off_without_dates(): void
    {
        config(['launch.intro.ends_at' => null]);

        $this->assertFalse(LaunchIntro::active(CarbonImmutable::parse('2026-11-30 12:00:00', 'America/Mexico_City')));
    }

    public function test_home_shares_the_intro_during_the_launch(): void
    {
        $this->withoutVite();
        Redis::shouldReceive('get')->andReturn(null);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 12:00:00', 'America/Mexico_City'));

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('launchIntro.cooldownHours', 3)
        );
    }

    public function test_home_does_not_share_the_intro_after_the_launch(): void
    {
        $this->withoutVite();
        Redis::shouldReceive('get')->andReturn(null);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 00:00:01', 'America/Mexico_City'));

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('launchIntro', null)
        );
    }
}
