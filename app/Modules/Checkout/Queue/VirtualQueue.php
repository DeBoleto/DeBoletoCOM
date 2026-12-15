<?php

namespace App\Modules\Checkout\Queue;

/**
 * Fila virtual por evento. Mientras está encendida, elegir asientos requiere
 * un pase; los pases se entregan por orden de llegada a un ritmo fijo de
 * personas por minuto.
 */
interface VirtualQueue
{
    /**
     * Evento con la fila encendida, o null si está apagada.
     *
     * @return array{rate: int, slug: string, name: string}|null
     */
    public function settings(int $eventId): ?array;

    public function eventForSlug(string $slug): ?int;

    /**
     * @return list<int>
     */
    public function enabledEvents(): array;

    public function enable(int $eventId, string $slug, string $name, int $rate): void;

    /**
     * Apaga la fila y borra los turnos y pases del evento.
     */
    public function disable(int $eventId): void;

    /**
     * Forma al visitante (o consulta su turno si ya trae uno) y marca que
     * sigue esperando. `ahead` es cuántas personas tiene delante, `number`
     * su número de llegada y `serving` el número que sigue en entrar.
     *
     * @return array{status: 'active'|'waiting', token: string, ahead: int, number: int, serving: int}
     */
    public function enter(int $eventId, ?string $token): array;

    /**
     * Saca de la fila a quien dejó de esperar, quita los pases vencidos y
     * entrega pases a las siguientes `$amount` personas.
     *
     * @return array{released: int, dropped: int}
     */
    public function release(int $eventId, int $amount): array;

    /**
     * @return array{waiting: int, active: int}
     */
    public function counts(int $eventId): array;
}
