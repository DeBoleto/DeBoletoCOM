<?php

namespace Tests\Support;

use App\Modules\Checkout\Queue\VirtualQueue;
use Illuminate\Support\Str;

/**
 * Fila virtual en memoria con las mismas reglas que RedisVirtualQueue.
 */
class InMemoryVirtualQueue implements VirtualQueue
{
    /** @var array<int, array{rate: int, slug: string, name: string}> */
    private array $events = [];

    /** @var array<int, list<string>> */
    private array $waiting = [];

    /** @var array<int, array<string, int>> */
    private array $seen = [];

    /** @var array<int, array<string, int>> */
    private array $active = [];

    /** @var array<int, array<string, int>> */
    private array $numbers = [];

    /** @var array<int, int> */
    private array $sequence = [];

    public function settings(int $eventId): ?array
    {
        return $this->events[$eventId] ?? null;
    }

    public function eventForSlug(string $slug): ?int
    {
        foreach ($this->events as $eventId => $settings) {
            if ($settings['slug'] === $slug) {
                return $eventId;
            }
        }

        return null;
    }

    public function enabledEvents(): array
    {
        return array_keys($this->events);
    }

    public function enable(int $eventId, string $slug, string $name, int $rate): void
    {
        $this->events[$eventId] = ['rate' => max(1, $rate), 'slug' => $slug, 'name' => $name];
    }

    public function disable(int $eventId): void
    {
        unset($this->events[$eventId], $this->waiting[$eventId], $this->seen[$eventId], $this->active[$eventId], $this->numbers[$eventId], $this->sequence[$eventId]);
    }

    public function enter(int $eventId, ?string $token): array
    {
        $now = $this->now();
        $waiting = $this->waiting[$eventId] ?? [];

        if ($token !== null && $token !== '') {
            if (($this->active[$eventId][$token] ?? 0) > $now) {
                return ['status' => 'active', 'token' => $token, 'ahead' => 0, 'number' => 0, 'serving' => 0];
            }

            $rank = array_search($token, $waiting, true);

            if ($rank !== false) {
                $this->seen[$eventId][$token] = $now;

                return ['status' => 'waiting', 'token' => $token, 'ahead' => $rank, 'number' => $this->numbers[$eventId][$token], 'serving' => $this->serving($eventId)];
            }
        }

        $token = Str::random(40);
        $this->waiting[$eventId][] = $token;
        $this->seen[$eventId][$token] = $now;
        $this->numbers[$eventId][$token] = $this->sequence[$eventId] = ($this->sequence[$eventId] ?? 0) + 1;

        return ['status' => 'waiting', 'token' => $token, 'ahead' => count($this->waiting[$eventId]) - 1, 'number' => $this->numbers[$eventId][$token], 'serving' => $this->serving($eventId)];
    }

    public function release(int $eventId, int $amount): array
    {
        $now = $this->now();
        $cutoff = $now - (int) config('checkout.virtual_queue.abandon_seconds', 180) * 1000;

        $this->active[$eventId] = array_filter($this->active[$eventId] ?? [], fn (int $expires) => $expires > $now);

        $stale = array_keys(array_filter($this->seen[$eventId] ?? [], fn (int $seen) => $seen <= $cutoff));
        $this->waiting[$eventId] = array_values(array_diff($this->waiting[$eventId] ?? [], $stale));

        foreach ($stale as $token) {
            unset($this->seen[$eventId][$token]);
        }

        $released = array_splice($this->waiting[$eventId], 0, max(0, $amount));

        foreach ($released as $token) {
            unset($this->seen[$eventId][$token]);
            $this->active[$eventId][$token] = $now + (int) config('checkout.virtual_queue.access_minutes', 15) * 60000;
        }

        return ['released' => count($released), 'dropped' => count($stale)];
    }

    public function counts(int $eventId): array
    {
        $now = $this->now();

        return [
            'waiting' => count($this->waiting[$eventId] ?? []),
            'active' => count(array_filter($this->active[$eventId] ?? [], fn (int $expires) => $expires > $now)),
        ];
    }

    private function serving(int $eventId): int
    {
        $first = $this->waiting[$eventId][0] ?? null;

        return $first === null ? 0 : $this->numbers[$eventId][$first];
    }

    private function now(): int
    {
        return (int) now()->getTimestampMs();
    }
}
