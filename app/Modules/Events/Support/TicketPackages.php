<?php

namespace App\Modules\Events\Support;

use App\Modules\Events\Models\EventosLocalidadesPaquetes;
use App\Modules\Orders\Enums\PaymentType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

/**
 * Paquetes "N boletos por $X" vigentes (eventos_localidades_paquetes, los
 * captura deboletoadmin). El paquete propio de una zona reemplaza al del
 * evento (sin zona). Quién decide si aplica frente a otras promociones es
 * TicketPricing: el paquete no se combina con NxM, porcentajes, cupones ni
 * descuentos de taquilla.
 */
class TicketPackages
{
    /** @var array<string, array<int|string, TicketPackage>> */
    private array $cache = [];

    public function forLocality(int $eventId, int $localityId, PaymentType $channel): ?TicketPackage
    {
        $packages = $this->forEvent($eventId, $channel);

        return $packages[$localityId] ?? $packages['all'] ?? null;
    }

    /**
     * Paquetes vigentes del evento por zona (la llave 'all' es el del evento completo).
     *
     * @return array<int|string, TicketPackage>
     */
    public function forEvent(int $eventId, PaymentType $channel): array
    {
        $key = $eventId.':'.self::channelOf($channel);

        return $this->cache[$key] ??= $this->load($eventId, $channel);
    }

    /**
     * @param  list<int>  $eventIds
     * @return array<int, array<int|string, TicketPackage>>
     */
    public function forEvents(array $eventIds, PaymentType $channel): array
    {
        return collect($eventIds)->mapWithKeys(fn (int $id) => [$id => $this->forEvent($id, $channel)])->all();
    }

    private function load(int $eventId, PaymentType $channel): array
    {
        $now = Carbon::now(config('boxoffice.timezone'))->format('Y-m-d H:i:s');

        try {
            $rows = EventosLocalidadesPaquetes::query()
                ->where('pk_evento', $eventId)
                ->where('eliminado', 0)
                ->whereIn('canal', [self::channelOf($channel), EventosLocalidadesPaquetes::CHANNEL_BOTH])
                ->where(fn ($query) => $query->whereNull('fecha_inicio')->orWhere('fecha_inicio', '<=', $now))
                ->where(fn ($query) => $query->whereNull('fecha_fin')->orWhere('fecha_fin', '>=', $now))
                ->where('boletos', '>=', 2)
                ->where('precio_total', '>', 0)
                ->orderBy('pk_evento_localidad_paquete')
                ->get();
        } catch (QueryException) {
            return [];
        }

        $packages = [];

        foreach ($rows as $row) {
            $packages[$row->pk_evento_localidad ?? 'all'] ??= new TicketPackage(
                $row->pk_evento_localidad_paquete, $row->boletos, $row->precio_total,
            );
        }

        return $packages;
    }

    private static function channelOf(PaymentType $channel): int
    {
        return $channel === PaymentType::Web ? EventosLocalidadesPaquetes::CHANNEL_WEB : EventosLocalidadesPaquetes::CHANNEL_BOX_OFFICE;
    }
}
