<?php

namespace App\Modules\Checkout\Services;

use App\Modules\BoxOffice\Services\Checkout\SaleCatalog;
use App\Modules\BoxOffice\Services\Checkout\TicketPricing;
use App\Modules\Events\Models\Eventos;
use App\Modules\Events\Models\EventosLocalidades;
use App\Modules\Events\Models\EventosLocalidadesEspeciales;
use App\Modules\Events\Models\EventosLocalidadesPromos;
use App\Modules\Events\Models\Views\EventoFuncionVista;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Events\Support\SaleOpening;
use App\Modules\Events\Support\TicketPackage;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Tickets\Models\EventoEstacionamientoBoleto;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Lo que el sitio público puede vender: eventos publicados con venta web,
 * funciones abiertas y localidades no cerradas.
 */
class WebCatalog
{
    public function __construct(
        private readonly SaleCatalog $catalog,
        private readonly TicketPricing $pricing,
    ) {}

    /** @var array<int, bool> */
    private array $feesIncluded = [];

    public function eventBySlug(string $slug): EventoVista
    {
        $event = EventoVista::query()->where('friendly_url', $slug)->first();

        abort_unless($event !== null && $this->isSellable($event), 404);
        $this->ensureSaleOpened($event);

        return $event;
    }

    public function event(int $eventId): EventoVista
    {
        $event = EventoVista::query()->find($eventId);

        abort_unless($event !== null && $this->isSellable($event), 404);
        $this->ensureSaleOpened($event);

        return $event;
    }

    public function eventRow(int $eventId): Eventos
    {
        return Eventos::query()->findOrFail($eventId);
    }

    /**
     * Antes de la apertura de la venta en línea (eventos.apertura_venta_web) no se
     * entra al checkout: se regresa al detalle del evento, que muestra la fecha.
     */
    private function ensureSaleOpened(EventoVista $event): void
    {
        $pending = SaleOpening::pending(SaleOpening::storedFor($event->pk_evento));

        if ($pending === null) {
            return;
        }

        $message = 'La venta en línea abre el '.$pending['label'].'.';

        throw new HttpResponseException(request()->expectsJson()
            ? response()->json(['message' => $message], 403)
            : redirect()->route('event.detail', (string) $event->getAttribute('friendly_url'))->with('error', $message));
    }

    public function isSellable(EventoVista $event): bool
    {
        return $event->pk_evento_status === Eventos::STATUS_PUBLISHED && (int) $event->getAttribute('bool_venta_web') === 1;
    }

    /**
     * @return Collection<int, EventoFuncionVista>
     */
    public function openFunctions(int $eventId): Collection
    {
        return EventoFuncionVista::query()
            ->where('pk_evento', $eventId)
            ->where('cerrado', 0)
            ->orderBy('fecha')
            ->get();
    }

    public function openFunction(int $eventId, int $functionId): EventoFuncionVista
    {
        return $this->openFunctions($eventId)->firstWhere('pk_evento_funcion', $functionId) ?? abort(404);
    }

    /**
     * @return Collection<int, EventosLocalidades>
     */
    public function openLocalities(int $eventId): Collection
    {
        return $this->catalog->localities($eventId)
            ->reject(fn (EventosLocalidades $locality) => (int) $locality->getAttribute('cerrada') === 1)
            ->values();
    }

    /**
     * Mapa del recinto sin las secciones marcadas como no visibles en web
     * (section@web="false"); esas solo se venden en taquilla.
     */
    public function stage(EventoVista $event, Collection $localities): ?array
    {
        $stage = $this->catalog->stage($event, $localities);

        if ($stage === null) {
            return null;
        }

        $stage['sections'] = array_values(array_filter($stage['sections'], fn (array $section) => $section['web']));

        return $stage;
    }

    public function section(?array $stage, string $sectionId): ?array
    {
        return $this->catalog->section($stage, $sectionId);
    }

    /**
     * @return array<string, string>
     */
    public function seatStatuses(int $eventId, int $functionId, int $localityId): array
    {
        return $this->catalog->seatStatuses($eventId, $functionId, $localityId);
    }

    public function maxTickets(int $eventId): int
    {
        return (int) (config('checkout.max_tickets_events')[$eventId] ?? config('checkout.max_tickets'));
    }

    public function listPrice(EventoVista $event, EventosLocalidades $locality): float
    {
        return $this->displayPrice($event, $locality, $this->pricing->listPrice($event, $locality));
    }

    /**
     * El mapa muestra los precios con el cargo por servicio de DeBoleto
     * (eventos.precio_con_comision); por defecto, solo el precio del boleto.
     */
    public function pricesIncludeFees(int $eventId): bool
    {
        return $this->feesIncluded[$eventId] ??= (int) Eventos::query()->whereKey($eventId)->value('precio_con_comision') === 1;
    }

    /**
     * Precio que se muestra en el mapa. Solo es informativo: el cobro lo calcula TicketPricing.
     */
    public function displayPrice(EventoVista $event, EventosLocalidades $locality, float $price, ?EventosLocalidadesEspeciales $special = null): float
    {
        $fee = $this->pricesIncludeFees($event->pk_evento) ? $this->pricing->serviceFee($event, $locality, $price, $special) : 0.0;

        return round($price + $fee, 2);
    }

    /**
     * @return array{count: int, label: string}|null
     */
    public function promotion(EventoVista $event, EventosLocalidades $locality): ?array
    {
        $promotion = $this->pricing->promotionFor($event, $locality);

        if ($promotion <= 0) {
            return null;
        }

        $label = $promotion === (int) config('boxoffice.four_for_two_code', 42)
            ? '4x2'
            : ($promotion + 1).'x'.$promotion;

        return ['count' => $promotion, 'label' => $label];
    }

    /**
     * Paquete "N boletos por $X" que aplica en línea a la localidad.
     *
     * @return array{tickets: int, total: float, label: string}|null
     */
    public function package(EventoVista $event, EventosLocalidades $locality): ?array
    {
        $package = $this->pricing->package($event, $locality, PaymentType::Web);

        if ($package === null || ! $this->pricesIncludeFees($event->pk_evento)) {
            return $package?->toArray();
        }

        $fee = $this->pricing->serviceFee($event, $locality, $package->total / $package->tickets) * $package->tickets;

        return (new TicketPackage($package->id, $package->tickets, round($package->total + $fee, 2)))->toArray();
    }

    /**
     * Tipos de boleto especiales que el sitio ofrece para la localidad.
     *
     * @return list<array{id: int, name: string, price: float}>
     */
    public function specials(EventoVista $event, EventosLocalidades $locality): array
    {
        if (in_array($event->pk_evento, config('checkout.specials.disabled_events'), true)) {
            return [];
        }

        return $locality->especiales
            ->map(fn (EventosLocalidadesEspeciales $special) => [
                'id' => $special->pk_evento_localidad_especiales,
                'name' => $special->evento_localidad,
                'price' => $this->displayPrice($event, $locality, (float) $special->precio, $special),
            ])
            ->values()
            ->all();
    }

    /**
     * En legacy el tipo especial solo se ofrece en cada segundo boleto.
     */
    public function specialsOnEveryTicket(int $eventId): bool
    {
        return in_array($eventId, config('checkout.specials.every_ticket_events'), true);
    }

    public function volumeDiscount(EventosLocalidades $locality): ?EventosLocalidadesPromos
    {
        return EventosLocalidadesPromos::query()->where('pk_evento_localidad', $locality->pk_evento_localidad)->first();
    }

    /**
     * Producto adicional (estacionamiento o Meet & Greet) mientras haya cupo.
     *
     * @return array{label: string, price: float}|null
     */
    public function parkingOffer(Eventos $event): ?array
    {
        $capacity = (int) $event->getAttribute('estacionamiento');

        if ($capacity <= 0) {
            return null;
        }

        $sold = EventoEstacionamientoBoleto::query()->where('pk_evento', $event->pk_evento)->count();

        if ($sold >= $capacity) {
            return null;
        }

        return [
            'label' => config('checkout.parking_labels')[$event->pk_evento] ?? config('checkout.parking_label'),
            'price' => (float) $event->getAttribute('estacionamiento_precio'),
        ];
    }

    /**
     * Texto de reglas de la localidad, sin HTML.
     */
    public function rules(EventosLocalidades $locality): ?string
    {
        if (! (int) $locality->getAttribute('reglas')) {
            return null;
        }

        $text = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", (string) $locality->getAttribute('reglas_text')))));

        return $text === '' ? null : $text;
    }
}
