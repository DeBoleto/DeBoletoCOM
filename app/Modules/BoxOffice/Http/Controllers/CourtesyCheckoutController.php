<?php

namespace App\Modules\BoxOffice\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BoxOffice\Exceptions\SeatsUnavailableException;
use App\Modules\BoxOffice\Http\Requests\CreateCourtesiesRequest;
use App\Modules\BoxOffice\Http\Requests\PickSeatsRequest;
use App\Modules\BoxOffice\Http\Requests\SendWhatsAppRequest;
use App\Modules\BoxOffice\Policies\BoxOfficeAbilities;
use App\Modules\BoxOffice\Services\Checkout\BoxOfficeSeatHolds;
use App\Modules\BoxOffice\Services\Checkout\CheckoutState;
use App\Modules\BoxOffice\Services\Checkout\CheckoutStore;
use App\Modules\BoxOffice\Services\Checkout\ConfirmationGuard;
use App\Modules\BoxOffice\Services\Checkout\PurchaseService;
use App\Modules\BoxOffice\Services\Checkout\SaleCatalog;
use App\Modules\BoxOffice\Services\Checkout\SeatPickerProps;
use App\Modules\BoxOffice\Services\Checkout\SeatSelectionResolver;
use App\Modules\BoxOffice\Services\Checkout\TicketLine;
use App\Modules\BoxOffice\Services\Delivery\WhatsAppTicketSender;
use App\Modules\BoxOffice\Services\Printing\TicketPrintService;
use App\Modules\BoxOffice\Support\EventImage;
use App\Modules\Events\Models\Eventos;
use App\Modules\Events\Models\Views\EventoFuncionVista;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Events\Models\Views\UsuarioEventoVista;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Models\EventosCompras;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Creación de cortesías: evento → función y asientos → confirmación →
 * entrega (impresión, PDF, ZIP con un PDF por boleto o WhatsApp).
 */
class CourtesyCheckoutController extends Controller
{
    private readonly CheckoutStore $store;

    public function __construct(CheckoutStore $store, private readonly SaleCatalog $catalog, private readonly BoxOfficeSeatHolds $holds)
    {
        $this->store = $store->for(request()->routeIs('admin.*') ? 'admin.courtesy' : 'courtesy');
    }

    public function events(Request $request): Response
    {
        $events = UsuarioEventoVista::query()
            ->delUsuario($request->user()->pk_usuario)
            ->whereIn('pk_evento_status', [Eventos::STATUS_DRAFT, Eventos::STATUS_PUBLISHED])
            ->where('fin_fecha', '>=', now(config('boxoffice.timezone'))->toDateString())
            ->orderBy('inicio_fecha')
            ->get(['pk_evento', 'evento', 'imagen', 'escenario', 'ciudad', 'estado', 'inicio_fecha_natural']);

        return Inertia::render('BoxOffice/Tickets/Index', [
            'title' => 'Crear cortesías',
            'actionLabel' => 'Crear cortesías',
            'actionRoute' => $this->routeName('selection'),
            'events' => $events->map(fn (UsuarioEventoVista $event) => [
                'id' => $event->pk_evento,
                'name' => $event->evento,
                'image' => EventImage::url($event->imagen),
                'venue' => $event->escenario,
                'city' => $event->ciudad,
                'state' => $event->estado,
                'date' => $event->inicio_fecha_natural,
            ])->values(),
        ]);
    }

    public function selection(SeatPickerProps $props, int $evento): Response
    {
        $event = $this->event($evento);
        $this->store->forget($evento);
        $this->holds->releaseAll();

        return Inertia::render('BoxOffice/Shared/PickSeats', $props->for($event) + [
            'title' => 'Crear cortesías',
            'submitRoute' => $this->routeName('selection.store'),
            'stageRoute' => $this->routeName('stage'),
            'cancelRoute' => $this->routeName('index'),
            'submitLabel' => 'Revisar cortesías',
            'showPrices' => false,
        ]);
    }

    public function storeSelection(PickSeatsRequest $request, SeatSelectionResolver $resolver, int $evento): RedirectResponse
    {
        $event = $this->event($evento);
        $functionId = (int) $request->validated('funcion');

        if (! $this->catalog->functionBelongsToEvent($functionId, $evento)) {
            throw ValidationException::withMessages(['funcion' => 'La función no pertenece a este evento.']);
        }

        $resolved = $resolver->resolve($event, $functionId, $request->validated());
        $this->holds->claim($evento, $functionId, [$resolved]);
        ['locality' => $locality, 'section' => $section, 'seats' => $seats] = $resolved;

        $lines = array_map(
            fn (string $seat, int $index) => TicketLine::courtesy(
                $locality->pk_evento_localidad,
                $locality->evento_localidad,
                $seat === 'NA_NA' ? 'NA_NA'.$index : $seat,
            ),
            $seats,
            array_keys($seats),
        );

        $this->store->put(new CheckoutState(
            $evento, $functionId, PaymentType::Courtesy, $lines,
            $locality->pk_evento_localidad, $section['sectionId'], $section['capacity'],
        ));

        return redirect()->route($this->routeName('confirm'), $evento);
    }

    public function confirm(int $evento): Response|RedirectResponse
    {
        $event = $this->event($evento);
        $state = $this->store->get($evento);

        if ($state === null) {
            return redirect()->route($this->routeName('selection'), $evento);
        }

        if ($state->isPurchased()) {
            return redirect()->route($this->routeName('done'), $evento);
        }

        $function = EventoFuncionVista::query()->findOrFail($state->functionId);

        return Inertia::render('BoxOffice/Courtesies/Confirm', [
            'event' => SeatPickerProps::event($event),
            'function' => ['date' => $function->fecha_natural, 'time' => $function->hora_natural],
            'lines' => array_map(fn (TicketLine $line, int $index) => [
                'label' => $line->isGeneralAdmission() ? 'Boleto '.($index + 1) : $line->seat,
                'locality' => $line->localityName,
            ], $state->lines, array_keys($state->lines)),
            'confirmToken' => (string) Str::uuid(),
            'storeRoute' => $this->routeName('store'),
            'backRoute' => $this->routeName('selection'),
        ]);
    }

    public function store(CreateCourtesiesRequest $request, PurchaseService $purchases, ConfirmationGuard $guard, int $evento): RedirectResponse
    {
        $event = $this->event($evento);
        $state = $this->store->get($evento);

        if ($state === null) {
            return redirect()->route($this->routeName('selection'), $evento);
        }

        $cost = (float) $request->validated('costo');
        $priced = new CheckoutState(
            $state->eventId, $state->functionId, PaymentType::Courtesy,
            array_map(fn (TicketLine $line) => new TicketLine($line->localityId, $line->localityName, $line->seat, $cost, courtesy: true), $state->lines),
            $state->localityId, $state->sectionId, $state->capacity,
        );

        try {
            $purchaseId = $guard->once(
                "{$request->user()->pk_usuario}:courtesy:{$evento}:{$request->validated('token')}",
                fn () => $purchases->purchase($priced, $event, $request->user(), $request->validated('comentario'), expandTables: false)->pk_evento_compra,
            );
        } catch (SeatsUnavailableException $exception) {
            return redirect()->route($this->routeName('selection'), $evento)->with('error', $exception->getMessage());
        }

        if ($purchaseId === ConfirmationGuard::IN_PROGRESS) {
            return back()->with('error', 'Las cortesías ya se están generando. Espera un momento.');
        }

        $this->store->put($priced->withPurchase($purchaseId));

        return redirect()->route($this->routeName('done'), $evento);
    }

    public function done(TicketPrintService $printing, int $evento): Response|RedirectResponse
    {
        $event = $this->event($evento);
        $state = $this->store->get($evento);

        if ($state === null || ! $state->isPurchased()) {
            return redirect()->route($this->routeName('selection'), $evento);
        }

        return Inertia::render('BoxOffice/Shared/Delivered', [
            'title' => 'Cortesías creadas',
            'event' => SeatPickerProps::event($event),
            'purchaseId' => $state->purchaseId,
            'tickets' => count($state->lines),
            'printRoute' => $this->routeName('print'),
            'digitalRoute' => $this->routeName('digital'),
            'zipRoute' => $this->routeName('zip'),
            'whatsappRoute' => $this->routeName('whatsapp'),
            'formats' => $printing->catalog(),
            'defaultFormat' => $event->pk_boleto_formato_tipo,
            'finishRoute' => $this->routeName('finish'),
        ]);
    }

    public function print(Request $request, TicketPrintService $printing, int $evento): View
    {
        $event = $this->event($evento);
        $state = $this->store->get($evento);
        abort_unless($state?->isPurchased(), 404);

        $tickets = EventosCompras::query()->findOrFail($state->purchaseId)->boletos()->get();
        $format = $request->integer('formato') ?: $event->pk_boleto_formato_tipo;

        return $printing->printCourtesies($tickets, $request->user(), $format);
    }

    public function digital(Request $request, TicketPrintService $printing, int $evento): HttpResponse
    {
        return $printing->digitalPdf($this->createdPurchase($evento), $request->user());
    }

    public function zip(Request $request, TicketPrintService $printing, int $evento): HttpResponse
    {
        return $printing->digitalZip($this->createdPurchase($evento), $request->user());
    }

    public function whatsapp(SendWhatsAppRequest $request, WhatsAppTicketSender $sender, int $evento): JsonResponse
    {
        try {
            $sender->send($this->createdPurchase($evento), $request->validated('telefono'), $request->user());
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['message' => 'Las cortesías se enviaron por WhatsApp.']);
    }

    public function finish(int $evento): RedirectResponse
    {
        $this->store->forget($evento);
        $this->holds->releaseAll();

        return redirect()->route($this->routeName('index'))->with('success', 'Cortesías listas.');
    }

    /**
     * El asistente se usa desde taquilla y desde administración.
     */
    private function routeName(string $name): string
    {
        $prefix = request()->routeIs('admin.*') ? 'admin.events.courtesies.' : 'boxoffice.courtesies.create.';

        return $prefix.$name;
    }

    private function createdPurchase(int $evento): EventosCompras
    {
        $this->event($evento);
        $state = $this->store->get($evento);
        abort_unless($state?->isPurchased(), 404);

        return EventosCompras::query()->findOrFail($state->purchaseId);
    }

    private function event(int $eventId): EventoVista
    {
        Gate::authorize(BoxOfficeAbilities::EVENT, $eventId);

        return $this->catalog->event($eventId);
    }
}
