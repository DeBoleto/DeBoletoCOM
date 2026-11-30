<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

class LaunchIntro
{
    public static function forRequest(Request $request): ?array
    {
        if (! $request->routeIs(...config('launch.intro.routes', [])) || ! self::active()) {
            return null;
        }

        return ['cooldownHours' => (int) config('launch.intro.cooldown_hours', 3)];
    }

    public static function active(?CarbonInterface $now = null): bool
    {
        $timezone = config('launch.intro.timezone', 'America/Mexico_City');
        $starts = config('launch.intro.starts_at');
        $ends = config('launch.intro.ends_at');

        if (! $starts || ! $ends) {
            return false;
        }

        $now = CarbonImmutable::instance($now ?? now())->setTimezone($timezone);

        return $now->betweenIncluded(
            CarbonImmutable::parse($starts, $timezone),
            CarbonImmutable::parse($ends, $timezone),
        );
    }
}
