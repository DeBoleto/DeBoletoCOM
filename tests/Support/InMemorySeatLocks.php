<?php

namespace Tests\Support;

use App\Modules\Checkout\Support\RedisSeatLocks;

/**
 * Apartados en memoria con la misma lógica que los scripts Lua de
 * RedisSeatLocks, para que las pruebas no dependan de un Redis real.
 */
class InMemorySeatLocks extends RedisSeatLocks
{
    /** @var array<int, array<string, array{0: int, 1: string}>> función => campo => [caducidad_ms, dueño] */
    private array $holds = [];

    /** @var array<string, array<int, true>> */
    private array $owners = [];

    public function hold(int $functionId, string $localityName, array $seats, string $owner, int $limit, int $expiresAtMs): array
    {
        $now = $this->now();
        $requested = array_flip(array_map(fn (string $seat) => self::field($localityName, $seat), $seats));
        $mine = 0;

        foreach ($this->holds[$functionId] ?? [] as $field => [$expires, $holder]) {
            if ($expires <= $now) {
                continue;
            }

            if (isset($requested[$field])) {
                if ($holder !== $owner) {
                    return ['taken', $this->seatOf($field)];
                }
            } elseif ($holder === $owner) {
                $mine++;
            }
        }

        if ($mine + count($requested) > $limit) {
            return ['limit', ''];
        }

        foreach (array_keys($requested) as $field) {
            $this->holds[$functionId][$field] = [$expiresAtMs, $owner];
        }

        $this->owners[$owner][$functionId] = true;

        return ['ok', ''];
    }

    public function release(int $functionId, string $owner, array $fields, bool $except = false): int
    {
        $listed = array_flip($fields);
        $removed = 0;

        foreach ($this->holds[$functionId] ?? [] as $field => [, $holder]) {
            if ($holder === $owner && isset($listed[$field]) !== $except) {
                unset($this->holds[$functionId][$field]);
                $removed++;
            }
        }

        return $removed;
    }

    public function functionsOf(string $owner): array
    {
        return array_keys($this->owners[$owner] ?? []);
    }

    public function forgetOwner(string $owner): void
    {
        unset($this->owners[$owner]);
    }

    public function refresh(string $owner, int $expiresAtMs): void
    {
        foreach ($this->functionsOf($owner) as $functionId) {
            foreach ($this->holds[$functionId] ?? [] as $field => [, $holder]) {
                if ($holder === $owner) {
                    $this->holds[$functionId][$field][0] = $expiresAtMs;
                }
            }
        }
    }

    public function active(int $functionId, string $localityName): array
    {
        $now = $this->now();
        $prefix = $localityName.self::SEPARATOR;
        $holds = [];

        foreach ($this->holds[$functionId] ?? [] as $field => [$expires, $holder]) {
            if (str_starts_with($field, $prefix) && $expires > $now) {
                $holds[$this->seatOf($field)] = $holder;
            }
        }

        return $holds;
    }

    public function sweep(): array
    {
        $changed = [];
        $now = $this->now();

        foreach ($this->holds as $functionId => $fields) {
            foreach ($fields as $field => [$expires]) {
                if ($expires <= $now) {
                    unset($this->holds[$functionId][$field]);
                    $changed[$functionId] = $functionId;
                }
            }
        }

        return array_values($changed);
    }

    /**
     * Asientos apartados vigentes en todas las funciones.
     *
     * @return list<string>
     */
    public function seats(?string $localityName = null): array
    {
        $now = $this->now();
        $seats = [];

        foreach ($this->holds as $fields) {
            foreach ($fields as $field => [$expires]) {
                if ($expires > $now && ($localityName === null || str_starts_with($field, $localityName.self::SEPARATOR))) {
                    $seats[] = $this->seatOf($field);
                }
            }
        }

        sort($seats);

        return $seats;
    }

    /**
     * Simula que pasó el tiempo para todos los apartados.
     */
    public function age(int $milliseconds): void
    {
        foreach ($this->holds as $functionId => $fields) {
            foreach (array_keys($fields) as $field) {
                $this->holds[$functionId][$field][0] -= $milliseconds;
            }
        }
    }

    private function seatOf(string $field): string
    {
        $position = strrpos($field, self::SEPARATOR);

        return $position === false ? $field : substr($field, $position + 1);
    }

    private function now(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}
