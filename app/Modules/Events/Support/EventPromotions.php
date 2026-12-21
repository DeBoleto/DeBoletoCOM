<?php

namespace App\Modules\Events\Support;

use App\Modules\Events\Models\Eventos;
use App\Modules\Events\Models\EventosLocalidades;
use App\Modules\Orders\Enums\PaymentType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Etiquetas de las promociones de un evento para mostrarlas en tarjetas y
 * mapas, con las mismas reglas del cobro (TicketPricing): el "N+1 x N" de la
 * localidad reemplaza al del evento y los porcentajes del evento y de la
 * localidad se suman al precio. Los eventos sin promociones configurados en
 * boxoffice.rules.promotion_disabled_events solo conservan el "N+1 x N" de la
 * localidad. Las zonas sin otra promoción muestran su paquete ("2 por $1,000",
 * ver TicketPackages) si sale más barato que el precio normal.
 */
class EventPromotions
{
    public function __construct(private readonly TicketPackages $packages) {}

    /**
     * @return array{general: string|null, zones: array<int, array{label: string, own: bool}>, badge: array{label: string, scope: 'general'|'zones'}|null}
     */
    public function forEvent(int $eventId, PaymentType $channel = PaymentType::Web): array
    {
        return $this->forEvents([$eventId], $channel)[$eventId] ?? self::none();
    }

    /**
     * @param  list<int>  $eventIds
     * @return array<int, array{general: string|null, zones: array<int, array{label: string, own: bool}>, badge: array{label: string, scope: 'general'|'zones'}|null}>
     */
    public function forEvents(array $eventIds, PaymentType $channel = PaymentType::Web): array
    {
        if ($eventIds === []) {
            return [];
        }

        $events = Eventos::query()
            ->whereIn('pk_evento', $eventIds)
            ->get(['pk_evento', 'promocion', 'promocion_porcentaje'])
            ->keyBy('pk_evento');

        $localities = EventosLocalidades::query()
            ->whereIn('pk_evento', $eventIds)
            ->orderBy('pk_evento_localidad')
            ->get(['pk_evento_localidad', 'pk_evento', 'precio', 'promocion', 'promocion_porcentaje'])
            ->groupBy('pk_evento');

        return $events->map(fn (Eventos $event) => $this->summary(
            $event,
            $localities->get($event->pk_evento, collect()),
            $this->packages->forEvent($event->pk_evento, $channel),
        ))->all();
    }

    /**
     * Texto de la etiqueta de cada evento con promoción, para las tarjetas
     * del sitio. Se guarda unos minutos porque el inicio lo pide en cada visita.
     *
     * @param  list<int>  $eventIds
     * @return array<int, string>
     */
    public function badges(array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }

        sort($eventIds);

        return Cache::remember('event_promotion_badges:'.md5(implode(',', $eventIds)), 120, fn () => collect($this->forEvents($eventIds))
            ->map(fn (array $promotions) => self::badgeText($promotions['badge']))
            ->filter()
            ->all());
    }

    /**
     * Etiqueta de promoción de cada evento del listado de Redis: el texto que
     * trae (promocion_text) o, si no viene, la que se arma con lo capturado en el admin.
     *
     * @param  array<int, array<string, mixed>>  $events
     * @return array<int, string>
     */
    public function labels(array $events): array
    {
        $events = collect($events);

        $badges = rescue(fn () => $this->badges($events
            ->filter(fn ($e) => trim((string) ($e['promocion_text'] ?? '')) === '')
            ->pluck('id')->map(fn ($id) => (int) $id)->filter()->values()->all()), []);

        return $events
            ->mapWithKeys(fn ($e) => [
                (int) ($e['id'] ?? 0) => self::normalizeText((string) ($e['promocion_text'] ?? '')) ?: ($badges[(int) ($e['id'] ?? 0)] ?? null),
            ])
            ->filter()
            ->all();
    }

    /**
     * @param  array{label: string, scope: 'general'|'zones'}|null  $badge
     */
    public static function badgeText(?array $badge): ?string
    {
        if ($badge === null) {
            return null;
        }

        return $badge['scope'] === 'zones' && $badge['label'] !== 'Promociones' ? $badge['label'].' en zonas' : $badge['label'];
    }

    /**
     * Texto de promoción que llega de Redis: el código del 4x2 se guarda como
     * promoción 42, y el texto armado como "N+1 x N" sale "43x42".
     */
    public static function normalizeText(string $text): string
    {
        $code = (int) config('boxoffice.four_for_two_code', 42);

        return trim((string) preg_replace('/\b'.($code + 1).'\s*x\s*'.$code.'\b/i', '4x2', $text));
    }

    /**
     * Promociones del detalle del evento: la lista por zona de Redis (`promociones`, "General: 25%",
     * "VIP: 2x1") y el resumen (`promocion_text`) solo si no repite una de la lista; el resumen es
     * la promoción del evento o la de su primera zona, así que casi siempre ya está, y solo agrega
     * algo cuando es el paquete ("2 por $1,000").
     *
     * @param  array<int, mixed>  $items
     * @return list<string>
     */
    public static function detailList(string $summary, array $items): array
    {
        $items = array_values(array_unique(array_filter(array_map(
            fn ($text) => self::normalizeText((string) $text),
            $items,
        ))));
        $summary = self::normalizeText($summary);
        $key = fn (string $text) => mb_strtolower(trim((string) preg_replace('/^[^:]*:\s*/u', '', $text)));
        $listed = array_map($key, $items);

        if ($summary === '' || in_array($key($summary), $listed, true)) {
            return $items;
        }

        return [$summary, ...$items];
    }

    public static function nxmLabel(int $count): ?string
    {
        if ($count <= 0) {
            return null;
        }

        return $count === (int) config('boxoffice.four_for_two_code', 42) ? '4x2' : ($count + 1).'x'.$count;
    }

    /**
     * @param  Collection<int, EventosLocalidades>  $localities
     * @param  array<int|string, TicketPackage>  $packages
     */
    private function summary(Eventos $event, Collection $localities, array $packages = []): array
    {
        $disabled = in_array($event->pk_evento, config('boxoffice.rules.promotion_disabled_events'), true);
        $eventCount = $disabled ? 0 : (int) $event->promocion;
        $eventPercent = $disabled ? 0.0 : (float) $event->promocion_porcentaje;

        $general = $this->label($eventCount, [$eventPercent]);
        $zones = [];

        foreach ($localities as $locality) {
            $label = $this->label(
                (int) $locality->promocion > 0 ? (int) $locality->promocion : $eventCount,
                [$eventPercent, $disabled ? 0.0 : (float) $locality->promocion_porcentaje],
            );

            $package = $label === null ? ($packages[$locality->pk_evento_localidad] ?? $packages['all'] ?? null) : null;

            if ($package !== null && $package->total < $package->tickets * (float) $locality->precio) {
                $label = $package->label();
            }

            if ($label !== null) {
                $zones[$locality->pk_evento_localidad] = ['label' => $label, 'own' => $label !== $general];
            }
        }

        $labels = array_values(array_unique(array_column($zones, 'label')));

        if ($general === null && isset($packages['all']) && count($zones) === $localities->count() && $labels === [$packages['all']->label()]) {
            $general = $packages['all']->label();
            $zones = array_map(fn (array $zone) => ['label' => $zone['label'], 'own' => false], $zones);
        }

        $own = array_values(array_unique(array_column(array_filter($zones, fn (array $zone) => $zone['own']), 'label')));

        $badge = match (true) {
            $general !== null => ['label' => $general, 'scope' => 'general'],
            count($own) === 1 => ['label' => $own[0], 'scope' => 'zones'],
            count($own) > 1 => ['label' => 'Promociones', 'scope' => 'zones'],
            default => null,
        };

        return ['general' => $general, 'zones' => $zones, 'badge' => $badge];
    }

    /**
     * @param  list<float>  $percents
     */
    private function label(int $count, array $percents): ?string
    {
        $parts = array_filter([self::nxmLabel($count)]);
        $discount = 1.0;

        foreach ($percents as $percent) {
            if ($percent > 0) {
                $discount *= 1 - $percent / 100;
            }
        }

        if ($discount < 1.0) {
            $parts[] = '-'.rtrim(rtrim(number_format((1 - $discount) * 100, 1, '.', ''), '0'), '.').'%';
        }

        return $parts === [] ? null : implode(' + ', $parts);
    }

    private static function none(): array
    {
        return ['general' => null, 'zones' => [], 'badge' => null];
    }
}
