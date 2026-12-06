<?php

namespace App\Modules\BoxOffice\Services\Checkout;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Session\Session;

/**
 * Persiste los asistentes de taquilla y administración (venta, cortesías,
 * cambios, reubicaciones) aislados por navegador, flujo y evento.
 *
 * El estado vive en caché, no en la sesión: el mapa hace peticiones en
 * segundo plano (apartar, recargar disponibilidad) y una que termine después
 * de "Revisar" reescribiría la sesión sin la selección recién guardada. La
 * sesión solo guarda el identificador del navegador, que no cambia al iniciar
 * o cerrar sesión en la otra área.
 */
class CheckoutStore
{
    public const SCOPE_KEY = 'boxoffice.store_scope';

    public function __construct(
        private readonly Session $session,
        private readonly Cache $cache,
        private readonly string $flow = 'checkout',
    ) {}

    /**
     * Mismo almacenamiento con otro espacio de nombres (cortesías, cambios…).
     */
    public function for(string $flow): self
    {
        return new self($this->session, $this->cache, $flow);
    }

    public function get(int $eventId): ?CheckoutState
    {
        $data = $this->cache->get($this->key($this->eventKey($eventId)));

        return is_array($data) ? CheckoutState::fromArray($data) : null;
    }

    public function put(CheckoutState $state): void
    {
        $this->putValue($this->eventKey($state->eventId), $state->toArray());
    }

    public function forget(int $eventId): void
    {
        $this->forgetValue($this->eventKey($eventId));
    }

    public function putValue(string $key, mixed $value): void
    {
        $this->cache->put($this->key($key), $value, now()->addMinutes($this->ttlMinutes()));
    }

    public function value(string $key): mixed
    {
        return $this->cache->get($this->key($key));
    }

    public function forgetValue(string $key): void
    {
        $this->cache->forget($this->key($key));
    }

    /**
     * Dueño de los apartados de asientos: la sesión actual.
     */
    public function owner(): string
    {
        return $this->session->getId();
    }

    /**
     * Llave en caché: navegador, flujo y llave dentro del flujo.
     */
    public static function cacheKey(string $scope, string $flow, string $key): string
    {
        return "boxoffice:store:{$scope}:{$flow}:{$key}";
    }

    private function key(string $key): string
    {
        return self::cacheKey($this->scope(), $this->flow, $key);
    }

    private function eventKey(int $eventId): string
    {
        return "event.{$eventId}";
    }

    /**
     * Identificador del navegador: el id de la sesión cuando se usó por
     * primera vez. Se queda guardado aunque el id de la sesión cambie.
     */
    private function scope(): string
    {
        $scope = $this->session->get(self::SCOPE_KEY);

        if (! is_string($scope) || $scope === '') {
            $scope = sha1($this->session->getId());
            $this->session->put(self::SCOPE_KEY, $scope);
        }

        return $scope;
    }

    private function ttlMinutes(): int
    {
        return max(120, (int) config('session.lifetime'));
    }
}
