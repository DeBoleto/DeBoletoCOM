<?php

namespace App\Modules\Checkout\Queue;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * Fila virtual en Redis. Por evento:
 *  - `virtual_queue:{e}:waiting` (zset turno → número de llegada),
 *  - `virtual_queue:{e}:seen` (zset turno → última consulta, ms),
 *  - `virtual_queue:{e}:active` (zset pase → vencimiento, ms),
 *  - `virtual_queue:{e}:seq` (contador de llegada).
 * Los eventos encendidos están en el hash `virtual_queue:events` y sus slugs
 * en `virtual_queue:slugs`. Los scripts Lua hacen cada paso atómico.
 */
class RedisVirtualQueue implements VirtualQueue
{
    private const EVENTS = 'virtual_queue:events';

    private const SLUGS = 'virtual_queue:slugs';

    private const ENTER = <<<'LUA'
local now = tonumber(ARGV[1])
local token = ARGV[2]
local function front()
    local first = redis.call('ZRANGE', KEYS[1], 0, 0, 'WITHSCORES')
    return tonumber(first[2])
end
if token ~= '' then
    local expires = redis.call('ZSCORE', KEYS[3], token)
    if expires and tonumber(expires) > now then
        return {'active', token, 0, 0, 0}
    end
    local rank = redis.call('ZRANK', KEYS[1], token)
    if rank then
        redis.call('ZADD', KEYS[2], now, token)
        return {'waiting', token, rank, tonumber(redis.call('ZSCORE', KEYS[1], token)), front()}
    end
end
token = ARGV[3]
local number = redis.call('INCR', KEYS[4])
redis.call('ZADD', KEYS[1], number, token)
redis.call('ZADD', KEYS[2], now, token)
return {'waiting', token, redis.call('ZCARD', KEYS[1]) - 1, number, front()}
LUA;

    private const RELEASE = <<<'LUA'
local now = tonumber(ARGV[1])
redis.call('ZREMRANGEBYSCORE', KEYS[3], '-inf', now)
local stale = redis.call('ZRANGEBYSCORE', KEYS[2], '-inf', now - tonumber(ARGV[4]))
for _, token in ipairs(stale) do
    redis.call('ZREM', KEYS[1], token)
    redis.call('ZREM', KEYS[2], token)
end
local released = 0
local amount = tonumber(ARGV[2])
if amount > 0 then
    local popped = redis.call('ZPOPMIN', KEYS[1], amount)
    for i = 1, #popped, 2 do
        redis.call('ZREM', KEYS[2], popped[i])
        redis.call('ZADD', KEYS[3], now + tonumber(ARGV[3]), popped[i])
        released = released + 1
    end
end
return {released, #stale}
LUA;

    public function settings(int $eventId): ?array
    {
        $value = $this->redis()->hget(self::EVENTS, (string) $eventId);
        $settings = is_string($value) ? json_decode($value, true) : null;

        if (! is_array($settings)) {
            return null;
        }

        return [
            'rate' => max(1, (int) ($settings['rate'] ?? 0)),
            'slug' => (string) ($settings['slug'] ?? ''),
            'name' => (string) ($settings['name'] ?? ''),
        ];
    }

    public function eventForSlug(string $slug): ?int
    {
        $eventId = $this->redis()->hget(self::SLUGS, $slug);

        return is_numeric($eventId) ? (int) $eventId : null;
    }

    public function enabledEvents(): array
    {
        return array_map('intval', $this->redis()->hkeys(self::EVENTS));
    }

    public function enable(int $eventId, string $slug, string $name, int $rate): void
    {
        $previous = $this->settings($eventId);

        if ($previous !== null && $previous['slug'] !== '' && $previous['slug'] !== $slug) {
            $this->redis()->hdel(self::SLUGS, $previous['slug']);
        }

        $this->redis()->hset(self::EVENTS, (string) $eventId, json_encode(['rate' => max(1, $rate), 'slug' => $slug, 'name' => $name]));

        if ($slug !== '') {
            $this->redis()->hset(self::SLUGS, $slug, (string) $eventId);
        }
    }

    public function disable(int $eventId): void
    {
        $settings = $this->settings($eventId);

        if ($settings !== null && $settings['slug'] !== '') {
            $this->redis()->hdel(self::SLUGS, $settings['slug']);
        }

        $this->redis()->hdel(self::EVENTS, (string) $eventId);
        $this->redis()->del(...$this->keys($eventId));
    }

    public function enter(int $eventId, ?string $token): array
    {
        [$status, $token, $ahead, $number, $serving] = $this->redis()->eval(
            self::ENTER, 4, ...[...$this->keys($eventId), $this->nowMs(), (string) $token, Str::random(40)],
        );

        return ['status' => $status, 'token' => $token, 'ahead' => (int) $ahead, 'number' => (int) $number, 'serving' => (int) $serving];
    }

    public function release(int $eventId, int $amount): array
    {
        [$released, $dropped] = $this->redis()->eval(
            self::RELEASE, 3,
            ...[
                ...array_slice($this->keys($eventId), 0, 3),
                $this->nowMs(),
                max(0, $amount),
                (int) config('checkout.virtual_queue.access_minutes', 15) * 60000,
                (int) config('checkout.virtual_queue.abandon_seconds', 180) * 1000,
            ],
        );

        return ['released' => (int) $released, 'dropped' => (int) $dropped];
    }

    public function counts(int $eventId): array
    {
        [$waiting, , $active] = $this->keys($eventId);

        return [
            'waiting' => (int) $this->redis()->zcard($waiting),
            'active' => (int) $this->redis()->zcount($active, '('.$this->nowMs(), '+inf'),
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string} waiting, seen, active, seq
     */
    private function keys(int $eventId): array
    {
        return [
            "virtual_queue:{$eventId}:waiting",
            "virtual_queue:{$eventId}:seen",
            "virtual_queue:{$eventId}:active",
            "virtual_queue:{$eventId}:seq",
        ];
    }

    private function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    private function redis(): Connection
    {
        return Redis::connection(config('checkout.virtual_queue.redis_connection', 'default'));
    }
}
