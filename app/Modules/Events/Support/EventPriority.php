<?php

namespace App\Modules\Events\Support;

/**
 * Prioridad del evento en los listados del inicio (carrusel y "Cerca de ti"):
 * campo `prioridad` de eventos_activos_app / eventos_sidebar_app, que escriben
 * deboletoadmin (se edita en el detalle del evento) y el organizador (3).
 * 1 va primero; sin dato cuenta como 2, la prioridad por omisión.
 */
class EventPriority
{
    public const DEFAULT = 2;

    public static function of(mixed $event): int
    {
        $priority = is_array($event) ? ($event['prioridad'] ?? null) : null;

        return is_numeric($priority) && (int) $priority >= 1 ? (int) $priority : self::DEFAULT;
    }
}
