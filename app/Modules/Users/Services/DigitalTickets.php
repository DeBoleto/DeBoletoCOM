<?php

namespace App\Modules\Users\Services;

use App\Modules\BoxOffice\Support\Barcode;
use App\Modules\BoxOffice\Support\EventImage;
use App\Modules\Checkout\Services\RaceRegistration;
use App\Modules\Checkout\Services\TicketTransfers;
use App\Modules\Events\Models\EventosCategorias;
use App\Modules\Events\Models\Views\EventoFuncionVista;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Events\Support\EventSponsors;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Tickets\Models\EventoBoletoCarrera;
use App\Modules\Tickets\Models\EventoEstacionamientoBoleto;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use App\Modules\Users\Models\Usuarios;
use App\Support\Seo\SeoMeta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Compras y boletos digitales del perfil del cliente, con las reglas de
 * deboleto: solo las compras pagadas de eventos activos muestran sus boletos;
 * el QR lleva el id del boleto, igual que los boletos impresos y el PDF.
 */
class DigitalTickets
{
    private const ACTIVE_EVENT = 2;

    private const PDF_CATEGORY = 9;

    /**
     * Respuestas que no van en los datos del corredor: el nombre, el teléfono y el
     * contacto de emergencia tienen su propio lugar; el correo y la fecha de
     * nacimiento no se muestran en el enlace compartido.
     */
    private const OWN_PLACE_COLUMNS = ['nombre', 'telefono', 'correo', 'fecha_nacimiento', 'nombre_emergencia', 'telefono_emergencia'];

    public function __construct(
        private readonly RaceRegistration $registration,
        private readonly TicketTransfers $transfers,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function purchases(Usuarios $customer): array
    {
        $purchases = EventosCompras::query()
            ->where('pk_usuario', $customer->pk_usuario)
            ->where('pk_evento_compra_tipo', '!=', PaymentType::Courtesy->value)
            ->orderByDesc('creacion_fecha')
            ->limit((int) config('profile.purchases_limit'))
            ->get();

        if ($purchases->isEmpty()) {
            return [];
        }

        $events = EventoVista::query()->whereIn('pk_evento', $purchases->pluck('pk_evento')->unique())->get()->keyBy('pk_evento');
        $functions = EventoFuncionVista::query()->whereIn('pk_evento_funcion', $purchases->pluck('pk_evento_funcion')->unique())->get()->keyBy('pk_evento_funcion');
        $tickets = EventosFuncionesBoletos::query()
            ->visibles()
            ->whereIn('pk_evento_compra', $purchases->pluck('pk_evento_compra'))
            ->with('localidad:pk_evento_localidad,evento_localidad')
            ->orderBy('pk_evento_funcion_boleto')
            ->get(['pk_evento_funcion_boleto', 'pk_evento_compra', 'pk_evento_localidad', 'asiento', 'pk_evento_funcion_boleto_status'])
            ->groupBy('pk_evento_compra');
        $senders = $this->transfers->senders($purchases->pluck('pk_evento_compra')->map(fn ($id) => (int) $id)->all());

        return $purchases
            ->filter(fn (EventosCompras $purchase) => $events->has($purchase->pk_evento))
            ->map(function (EventosCompras $purchase) use ($events, $functions, $tickets, $senders) {
                $event = $events->get($purchase->pk_evento);
                $function = $functions->get($purchase->pk_evento_funcion);
                [$transferred, $own] = $tickets->get($purchase->pk_evento_compra, collect())
                    ->partition(fn (EventosFuncionesBoletos $ticket) => $ticket->isTransferred());

                return [
                    'code' => $purchase->codigo,
                    'folio' => $purchase->pk_evento_compra,
                    'event' => $this->event($event, $function),
                    'purchasedAt' => $purchase->creacion_fecha ? Carbon::parse($purchase->creacion_fecha)->toIso8601String() : null,
                    'total' => (float) $purchase->total_compra,
                    'tickets' => $own->count(),
                    'transferredTickets' => $transferred->count(),
                    'receivedFrom' => $senders[$purchase->pk_evento_compra] ?? null,
                    'localities' => $own->map(fn (EventosFuncionesBoletos $ticket) => $ticket->localidad?->evento_localidad)->filter()->unique()->values(),
                    'seats' => $own->reject(fn (EventosFuncionesBoletos $ticket) => $ticket->isGeneralAdmission())->pluck('asiento')->take(15)->values(),
                    'action' => $this->action($purchase, $event),
                ];
            })
            ->values()
            ->all();
    }

    public function ownedBy(Usuarios $customer, string $code): ?EventosCompras
    {
        return EventosCompras::query()->where('codigo', $code)->where('pk_usuario', $customer->pk_usuario)->first();
    }

    public function byCode(string $code): ?EventosCompras
    {
        return EventosCompras::query()->where('codigo', $code)->first();
    }

    /**
     * Motivo por el que la compra no muestra boletos, o null si los muestra.
     */
    public function unavailable(EventosCompras $purchase): ?string
    {
        if ($purchase->status() !== PurchaseStatus::Paid) {
            return 'Esta compra no tiene boletos disponibles.';
        }

        $event = EventoVista::query()->find($purchase->pk_evento);

        if ($event === null || (int) $event->pk_evento_status !== self::ACTIVE_EVENT) {
            return 'El evento de esta compra ya terminó.';
        }

        return null;
    }

    /**
     * @return array{event: array<string, mixed>, purchase: array<string, mixed>, tickets: list<array<string, mixed>>, sponsors: list<array<string, mixed>>}
     */
    public function pass(EventosCompras $purchase): array
    {
        $event = EventoVista::query()->findOrFail($purchase->pk_evento);
        $function = EventoFuncionVista::query()->find($purchase->pk_evento_funcion);
        $race = EventosCategorias::isRace($event->pk_evento_categoria);

        $tickets = $this->tickets($purchase);
        $runners = $race ? $this->runners($purchase, $tickets) : collect();

        $passes = $tickets->map(fn (EventosFuncionesBoletos $ticket, int $index) => [
            'id' => $ticket->pk_evento_funcion_boleto,
            'kind' => 'ticket',
            'number' => $index + 1,
            'locality' => $ticket->localidad?->evento_localidad,
            'special' => $ticket->localidadEspecial?->evento_localidad,
            'seat' => $this->seat($ticket),
            'courtesy' => (bool) $ticket->cortesia,
            'scanned' => (bool) $ticket->getAttribute('escaneado'),
            'transferred' => $ticket->isTransferred(),
            'qr' => $ticket->isTransferred() ? null : Barcode::qrDataUri($ticket->pk_evento_funcion_boleto, 320),
            'runner' => $this->runner($runners->get($ticket->pk_evento_funcion_boleto), (int) $event->pk_evento),
        ]);

        $valid = $tickets->reject(fn (EventosFuncionesBoletos $ticket) => $ticket->isTransferred())->first();
        $parking = EventoEstacionamientoBoleto::query()->where('pk_evento_compra', $purchase->pk_evento_compra)->get()
            ->map(fn (EventoEstacionamientoBoleto $pass, int $index) => [
                'id' => $valid?->pk_evento_funcion_boleto,
                'kind' => 'parking',
                'number' => $passes->count() + $index + 1,
                'locality' => 'Estacionamiento',
                'special' => $pass->lugar ?: null,
                'seat' => null,
                'courtesy' => false,
                'scanned' => (bool) $pass->getAttribute('asistencia'),
                'transferred' => false,
                'qr' => $valid === null ? null : Barcode::qrDataUri($valid->pk_evento_funcion_boleto, 320),
                'runner' => null,
            ]);

        return [
            'event' => $this->event($event, $function) + [
                'isRace' => $race,
            ],
            'purchase' => [
                'code' => $purchase->codigo,
                'folio' => $purchase->pk_evento_compra,
                'holder' => $purchase->usuario?->nombreCompleto(),
            ],
            'tickets' => $passes->concat($parking)->values()->all(),
            'sponsors' => EventSponsors::for($event->pk_evento, $race),
        ];
    }

    /**
     * El pase para Apple o Google Wallet: sin los boletos transferidos.
     *
     * @return array{event: array<string, mixed>, purchase: array<string, mixed>, tickets: list<array<string, mixed>>, sponsors: list<array<string, mixed>>}
     */
    public function walletPass(EventosCompras $purchase): array
    {
        $pass = $this->pass($purchase);
        $pass['tickets'] = array_values(array_filter($pass['tickets'], fn (array $ticket) => ! $ticket['transferred']));

        return $pass;
    }

    /**
     * Boletos vigentes de la compra (sin los transferidos) que tienen registro de corredor.
     *
     * @return Collection<int, array{ticket: EventosFuncionesBoletos, runner: EventoBoletoCarrera}>
     */
    public function runnersOf(EventosCompras $purchase): Collection
    {
        $tickets = $this->tickets($purchase)->reject(fn (EventosFuncionesBoletos $ticket) => $ticket->isTransferred())->values();
        $runners = $this->runners($purchase, $tickets);

        return $tickets
            ->filter(fn (EventosFuncionesBoletos $ticket) => $runners->has((int) $ticket->pk_evento_funcion_boleto))
            ->map(fn (EventosFuncionesBoletos $ticket) => ['ticket' => $ticket, 'runner' => $runners->get((int) $ticket->pk_evento_funcion_boleto)])
            ->values();
    }

    /**
     * @return list<int>
     */
    public function scanned(EventosCompras $purchase): array
    {
        return $this->tickets($purchase)
            ->filter(fn (EventosFuncionesBoletos $ticket) => (bool) $ticket->getAttribute('escaneado'))
            ->pluck('pk_evento_funcion_boleto')
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, EventosFuncionesBoletos>
     */
    private function tickets(EventosCompras $purchase): Collection
    {
        return EventosFuncionesBoletos::query()
            ->visibles()
            ->where('pk_evento_compra', $purchase->pk_evento_compra)
            ->with(['localidad:pk_evento_localidad,evento_localidad', 'localidadEspecial'])
            ->orderBy('pk_evento_funcion_boleto')
            ->get();
    }

    /**
     * Metadatos para la vista previa del enlace (WhatsApp, Messenger…): el
     * nombre, la descripción y la imagen del evento, como en deboletox. La
     * página no se indexa porque su enlace da acceso a los boletos.
     *
     * @param  array<string, mixed>  $event  El evento como lo arma pass().
     */
    public function seo(EventosCompras $purchase, array $event): array
    {
        $description = trim((string) EventoVista::query()->whereKey($purchase->pk_evento)->value('descripcion'));

        if ($description === '') {
            $when = trim(implode(' ', array_filter([$event['date'] ?? null, isset($event['time']) ? "a las {$event['time']} h" : null])));
            $where = $event['place'] ?? implode(', ', array_filter([$event['venue'] ?? null, $event['city'] ?? null]));
            $description = 'Boleto digital para '.$event['name'].($when !== '' ? ", {$when}" : '').($where !== '' ? " en {$where}" : '').'.';
        }

        return SeoMeta::make((string) $event['name'], $description)
            ->image($event['image'] ?? null)
            ->indexable(false)
            ->toArray();
    }

    private function event(EventoVista $event, ?EventoFuncionVista $function): array
    {
        return [
            'id' => $event->pk_evento,
            'name' => $event->evento,
            'slug' => (string) $event->getAttribute('friendly_url'),
            'image' => EventImage::url($event->imagen),
            'venue' => $event->escenario,
            'address' => $event->direccionVisible(),
            'place' => $event->direccionEvento(),
            'fullAddress' => $event->ubicacion()->fullAddress(),
            'city' => $event->ubicacion()->locality,
            'state' => $event->ubicacion()->state,
            'date' => $function?->fecha_natural,
            'time' => $function?->hora_natural,
            'iso' => $function?->fecha,
        ];
    }

    /**
     * @return array{type: string, label: string, url?: string}
     */
    private function action(EventosCompras $purchase, EventoVista $event): array
    {
        $status = $purchase->status();

        if ($status !== PurchaseStatus::Paid) {
            return ['type' => 'status', 'label' => match ($status) {
                PurchaseStatus::ChargedBack => 'Contracargo aceptado',
                PurchaseStatus::Rejected => 'Pago no completado',
                PurchaseStatus::Cancelled => 'Compra cancelada',
                PurchaseStatus::AwaitingTransfer => 'Esperando transferencia',
                PurchaseStatus::AwaitingPayment => 'Validando pago',
                PurchaseStatus::Transferred => 'Boletos transferidos',
                default => 'Sin boletos',
            }];
        }

        if ((int) $event->pk_evento_status !== self::ACTIVE_EVENT) {
            return ['type' => 'past', 'label' => 'Evento finalizado'];
        }

        if ((int) $event->pk_evento_categoria === self::PDF_CATEGORY) {
            return ['type' => 'pdf', 'label' => 'Descargar boletos', 'url' => route('profile.purchase.pdf', $purchase->codigo)];
        }

        if ((int) $event->bono === 1) {
            return ['type' => 'bond', 'label' => 'Registrar bonos', 'url' => config('boxoffice.bond_registration_url').$purchase->codigo];
        }

        return ['type' => 'ticket', 'label' => 'Ver boletos', 'url' => route('profile.ticket', $purchase->codigo)];
    }

    private function seat(EventosFuncionesBoletos $ticket): ?string
    {
        if ($ticket->isGeneralAdmission()) {
            return null;
        }

        return str_contains($ticket->asiento, '-') ? 'Mesa '.$ticket->asiento : $ticket->asiento;
    }

    /**
     * Registro de corredor de cada boleto. Como en deboletox, el registro que no
     * trae su boleto se asigna en orden a los boletos que quedaron sin uno.
     *
     * @param  Collection<int, EventosFuncionesBoletos>  $tickets
     * @return Collection<int, EventoBoletoCarrera>
     */
    private function runners(EventosCompras $purchase, Collection $tickets): Collection
    {
        $registrations = EventoBoletoCarrera::query()
            ->with('respuestas.pregunta.pregunta')
            ->where('pk_evento_compra', $purchase->pk_evento_compra)
            ->orderBy('pk_evento_boleto_carrera')
            ->get();

        $ticketIds = $tickets->pluck('pk_evento_funcion_boleto')->map(fn ($id) => (int) $id);
        [$linked, $loose] = $registrations->partition(fn (EventoBoletoCarrera $runner) => $ticketIds->contains((int) $runner->pk_evento_funcion_boleto));
        $byTicket = $linked->keyBy(fn (EventoBoletoCarrera $runner) => (int) $runner->pk_evento_funcion_boleto);
        $loose = $loose->values();

        foreach ($ticketIds->reject(fn (int $id) => $byTicket->has($id))->values() as $position => $id) {
            if ($loose->has($position)) {
                $byTicket->put($id, $loose->get($position));
            }
        }

        return $byTicket;
    }

    /**
     * @return array{name: string|null, number: int|null, phone: string|null, emergency: array{name: string|null, phone: string|null}, details: list<array{label: string, value: string}>}|null
     */
    private function runner(?EventoBoletoCarrera $runner, int $eventId): ?array
    {
        if ($runner === null) {
            return null;
        }

        $number = (int) $runner->getAttribute('num_participante');

        return [
            'name' => $this->text($runner->nombre),
            'number' => $number > 0 ? $number : null,
            'phone' => $this->text($runner->telefono),
            'emergency' => [
                'name' => $this->text($runner->nombre_emergencia),
                'phone' => $this->text($runner->telefono_emergencia),
            ],
            'details' => $runner->respuestas->isNotEmpty() ? $this->answers($runner) : $this->legacyDetails($runner, $eventId),
        ];
    }

    /**
     * Respuestas del cuestionario de la compra web, en el orden del cuestionario.
     *
     * @return list<array{label: string, value: string}>
     */
    private function answers(EventoBoletoCarrera $runner): array
    {
        return $runner->respuestas
            ->filter(fn ($answer) => $answer->pregunta?->pregunta !== null && $this->text($answer->respuesta) !== null)
            ->reject(fn ($answer) => in_array($this->registration->column($answer->pregunta->pregunta->pregunta), self::OWN_PLACE_COLUMNS, true))
            ->sortBy(fn ($answer) => $answer->pregunta->orden)
            ->map(fn ($answer) => ['label' => $answer->pregunta->pregunta->pregunta, 'value' => trim($answer->respuesta)])
            ->values()
            ->all();
    }

    /**
     * Talla, tipo de sangre y género del registro de deboletox.
     *
     * @return list<array{label: string, value: string}>
     */
    private function legacyDetails(EventoBoletoCarrera $runner, int $eventId): array
    {
        $config = (array) config('profile.race');
        $sizes = $config['event_sizes'][$eventId] ?? $config['sizes'] ?? [];
        $option = fn (array $options, $position) => $position > 0 ? ($options[(int) $position - 1] ?? null) : null;

        return collect([
            'Talla playera' => is_string($sizes) ? $sizes : $option($sizes, $runner->talla),
            'Tipo de sangre' => $option($config['blood_types'] ?? [], $runner->tipo_sangre),
            'Género' => $option($config['genders'] ?? [], $runner->getAttribute('genero')),
        ])
            ->filter()
            ->map(fn (string $value, string $label) => ['label' => $label, 'value' => $value])
            ->values()
            ->all();
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
