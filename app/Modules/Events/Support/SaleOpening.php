<?php

namespace App\Modules\Events\Support;

use App\Modules\Events\Models\Eventos;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Apertura de la venta en línea de un evento (eventos.apertura_venta_web, la pone
 * deboletoadmin). Es hora de México sin zona; NULL = la venta ya está abierta.
 * Antes de esa fecha el detalle del evento muestra la fecha en el botón de compra,
 * deshabilitado, y el checkout web no deja entrar.
 */
class SaleOpening
{
    public const TIMEZONE = 'America/Mexico_City';

    private const DAYS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

    private const MONTHS = [
        'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];

    /** Fecha de apertura guardada en la tabla eventos, o null (sin fecha, o si la columna aún no existe). */
    public static function storedFor(int $eventId): ?string
    {
        try {
            $value = Eventos::query()->whereKey($eventId)->value('apertura_venta_web');
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $value === null ? null : (string) $value;
    }

    /**
     * Si la venta aún no abre: la fecha en letras y los segundos que faltan; null si ya
     * está abierta (o la fecha no es válida).
     *
     * @return array{label: string, secondsLeft: int}|null
     */
    public static function pending(mixed $value, ?CarbonInterface $now = null): ?array
    {
        $opensAt = self::parse($value);
        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now());

        if ($opensAt === null || $now->greaterThanOrEqualTo($opensAt)) {
            return null;
        }

        return [
            'label' => self::label($opensAt),
            'secondsLeft' => (int) ceil($opensAt->getTimestamp() - $now->getTimestamp()),
        ];
    }

    /** "Martes 10 de junio a las 10:00 AM" (hora de México). */
    public static function label(CarbonInterface $date): string
    {
        $local = CarbonImmutable::instance($date)->setTimezone(self::TIMEZONE);

        return sprintf(
            '%s %d de %s a las %s',
            self::DAYS[$local->dayOfWeek],
            $local->day,
            self::MONTHS[$local->month - 1],
            $local->format('h:i A'),
        );
    }

    private static function parse(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value);
        }

        $text = trim((string) $value);

        if ($text === '' || str_starts_with($text, '0000-00-00')) {
            return null;
        }

        try {
            return CarbonImmutable::parse($text, self::TIMEZONE);
        } catch (Throwable) {
            return null;
        }
    }
}
