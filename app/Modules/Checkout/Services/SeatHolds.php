<?php

namespace App\Modules\Checkout\Services;

use App\Modules\Checkout\Exceptions\CheckoutException;
use App\Modules\Checkout\Exceptions\SeatHeldException;
use App\Modules\Checkout\Support\RedisSeatLocks;
use App\Modules\Events\Models\EventosLocalidades;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asientos apartados mientras alguien completa su compra en web o taquilla.
 *
 * Los apartados viven solo en Redis, que decide de forma atómica quién se
 * queda cada asiento. La compra final vuelve a validar en la base de datos
 * que nadie más lo haya vendido. Una retención caduca a los
 * `checkout.hold_minutes`.
 */
class SeatHolds
{
    public function __construct(
        private readonly RedisSeatLocks $locks,
        private readonly SeatUpdates $updates,
    ) {}

    /**
     * Aparta asientos numerados de una localidad; todos o ninguno. El límite
     * cuenta lo que el dueño ya tiene apartado en todas las zonas de la función.
     *
     * @param  list<string>  $seats
     *
     * @throws SeatHeldException
     */
    public function holdMany(int $eventId, int $functionId, EventosLocalidades $locality, array $seats, string $owner, int $limit): void
    {
        $seats = array_values(array_unique($seats));

        try {
            [$result, $seat] = $this->locks->hold($functionId, $locality->evento_localidad, $seats, $owner, $limit, $this->expiresAtMs());
        } catch (Throwable $exception) {
            Log::error('Redis de apartados no disponible.', ['error' => $exception->getMessage()]);

            throw new CheckoutException('No pudimos apartar los asientos en este momento. Intenta de nuevo.');
        }

        if ($result === 'taken') {
            throw SeatHeldException::for($seat);
        }

        if ($result === 'limit') {
            throw new CheckoutException("Puedes apartar hasta {$limit} boletos por compra.");
        }

        $sold = EventosFuncionesBoletos::query()
            ->where('pk_evento', $eventId)
            ->deFuncionYLocalidad($functionId, $locality->pk_evento_localidad)
            ->whereIn('asiento', $seats)
            ->value('asiento');

        if ($sold !== null) {
            $this->attempt(fn () => $this->locks->release($functionId, $owner, $this->fields($locality->evento_localidad, $seats)));

            throw SeatHeldException::for($sold);
        }

        $this->updates->changed($functionId);
    }

    public function release(int $eventId, int $functionId, EventosLocalidades $locality, string $seat, string $owner): void
    {
        $this->attempt(fn () => $this->locks->release($functionId, $owner, $this->fields($locality->evento_localidad, [$seat])));
        $this->updates->changed($functionId);
    }

    /**
     * Libera lo que el dueño tenga apartado en la función salvo los asientos
     * indicados (nombre de localidad => asientos).
     *
     * @param  array<string, list<string>>  $keep
     */
    public function releaseExcept(int $eventId, int $functionId, string $owner, array $keep): void
    {
        $fields = collect($keep)->flatMap(fn (array $seats, $localityName) => $this->fields((string) $localityName, array_map('strval', $seats)))->values()->all();
        $released = $this->attempt(fn () => $this->locks->release($functionId, $owner, $fields, except: true)) ?? 0;

        if ($released > 0) {
            $this->updates->changed($functionId);
        }
    }

    /**
     * Libera lo que el dueño tenga apartado en otras funciones.
     */
    public function releaseOtherFunctions(string $owner, int $functionId): void
    {
        foreach ($this->ownerFunctions($owner) as $candidate) {
            if ($candidate === $functionId) {
                continue;
            }

            $released = $this->attempt(fn () => $this->locks->release($candidate, $owner, [], except: true)) ?? 0;

            if ($released > 0) {
                $this->updates->changed($candidate);
            }
        }
    }

    public function releaseAll(string $owner): void
    {
        foreach ($this->ownerFunctions($owner) as $functionId) {
            $this->attempt(fn () => $this->locks->release($functionId, $owner, [], except: true));
            $this->updates->changed($functionId);
        }

        $this->attempt(fn () => $this->locks->forgetOwner($owner));
    }

    /**
     * Asientos que otras sesiones tienen apartados en la localidad.
     *
     * @return list<string>
     */
    public function heldByOthers(int $eventId, int $functionId, string $localityName, string $owner): array
    {
        return $this->seatsOf($functionId, $localityName, fn (string $holder) => $holder !== $owner);
    }

    /**
     * @return list<string>
     */
    public function heldBy(int $eventId, int $functionId, string $localityName, string $owner): array
    {
        return $this->seatsOf($functionId, $localityName, fn (string $holder) => $holder === $owner);
    }

    /**
     * Renueva las retenciones del dueño (al pasar al pago).
     */
    public function refresh(string $owner): void
    {
        $this->attempt(fn () => $this->locks->refresh($owner, $this->expiresAtMs()));
    }

    /**
     * Quita de Redis los apartados vencidos y avisa a los mapas abiertos.
     *
     * @return list<int> Funciones que cambiaron.
     */
    public function sweepExpired(): array
    {
        $changed = $this->locks->sweep();

        foreach ($changed as $functionId) {
            $this->updates->changed($functionId);
        }

        return $changed;
    }

    /**
     * @param  callable(string): bool  $holder
     * @return list<string>
     */
    private function seatsOf(int $functionId, string $localityName, callable $holder): array
    {
        $active = $this->attempt(fn () => $this->locks->active($functionId, $localityName)) ?? [];

        return array_map('strval', array_keys(array_filter($active, $holder)));
    }

    /**
     * @return list<int>
     */
    private function ownerFunctions(string $owner): array
    {
        return $this->attempt(fn () => $this->locks->functionsOf($owner)) ?? [];
    }

    /**
     * @param  list<string>  $seats
     * @return list<string>
     */
    private function fields(string $localityName, array $seats): array
    {
        return array_map(fn (string $seat) => RedisSeatLocks::field($localityName, $seat), $seats);
    }

    /**
     * Consultas y liberaciones toleran que Redis no responda: los apartados
     * caducan solos y la compra final valida en la base de datos.
     */
    private function attempt(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (Throwable $exception) {
            Log::warning('Redis de apartados no disponible.', ['error' => $exception->getMessage()]);

            return null;
        }
    }

    private function expiresAtMs(): int
    {
        return (int) floor(microtime(true) * 1000) + (int) config('checkout.hold_minutes') * 60000;
    }
}
