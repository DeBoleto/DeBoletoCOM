<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BoxOffice\Exceptions\SeatsUnavailableException;
use App\Modules\BoxOffice\Http\Requests\PickSeatsRequest;
use App\Modules\BoxOffice\Policies\BoxOfficeAbilities;
use App\Modules\BoxOffice\Services\Checkout\BoxOfficeSeatHolds;
use App\Modules\BoxOffice\Services\Checkout\CheckoutStore;
use App\Modules\BoxOffice\Services\Checkout\SaleCatalog;
use App\Modules\BoxOffice\Services\Checkout\SeatPickerProps;
use App\Modules\BoxOffice\Services\Checkout\SeatSelectionResolver;
use App\Modules\Dashboard\Services\TicketRelocation;
use App\Modules\Events\Models\EventosLocalidades;
use App\Modules\Events\Models\Views\EventoFuncionVista;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use App\Support\StageTables;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reubicación de boletos vendidos: boletos del folio → asientos nuevos en el
 * mapa de la misma función → confirmación con el precio a conservar.
 */
class TicketRelocationController extends Controller
{
    private readonly CheckoutStore $store;

    public function __construct(
        CheckoutStore $store,
        private readonly SaleCatalog $catalog,
        private readonly BoxOfficeSeatHolds $holds,
        private readonly TicketRelocation $relocation,
    ) {
        $this->store = $store->for('relocation');
    }

    public function tickets(Request $request, int $evento, int $compra): Response
    {
        $event = $this->event($evento);
        $purchase = EventosCompras::query()->where('pk_evento', $evento)->findOrFail($compra);
        $localities = EventosLocalidades::query()->where('pk_evento', $evento)->pluck('evento_localidad', 'pk_evento_localidad');
        $tickets = $purchase->boletos()->visibles()->orderBy('pk_evento_funcion_boleto')->get();
        $functions = EventoFuncionVista::query()->whereKey($tickets->pluck('pk_evento_funcion')->unique())->get()->keyBy('pk_evento_funcion');

        return Inertia::render('Admin/Tickets/Relocate/Select', [
            'event' => SeatPickerProps::event($event),
            'purchase' => [
                'id' => $purchase->pk_evento_compra,
                'payment' => PaymentType::tryFrom((int) $purchase->pk_evento_compra_tipo)?->label() ?? 'Desconocido',
            ],
            'tickets' => $tickets->map(fn (EventosFuncionesBoletos $ticket) => [
                'id' => $ticket->pk_evento_funcion_boleto,
                'function' => $ticket->pk_evento_funcion,
                'functionLabel' => ($function = $functions->get($ticket->pk_evento_funcion)) ? "{$function->fecha_natural} {$function->hora_natural} h" : null,
                'locality' => $localities->get($ticket->pk_evento_localidad),
                'seat' => $this->seatLabel($ticket->asiento),
                'price' => (float) $ticket->precio,
                'courtesy' => (bool) $ticket->cortesia,
                'blocked' => $this->relocation->blockedReason($ticket),
            ])->values(),
            'selected' => $request->integer('boleto') ?: null,
        ]);
    }

    public function storeTickets(Request $request, int $evento, int $compra): RedirectResponse
    {
        $this->event($evento);
        $validated = $request->validate(
            ['boletos' => ['required', 'array', 'min:1', 'max:'.(int) config('boxoffice.max_tickets_per_sale')], 'boletos.*' => ['integer', 'distinct']],
            ['boletos.required' => 'Elige al menos un boleto para reubicar.'],
        );

        $tickets = EventosFuncionesBoletos::query()
            ->where('pk_evento', $evento)
            ->where('pk_evento_compra', $compra)
            ->whereKey($validated['boletos'])
            ->orderBy('pk_evento_funcion_boleto')
            ->get();

        if ($tickets->count() !== count($validated['boletos'])) {
            throw ValidationException::withMessages(['boletos' => 'Los boletos elegidos no pertenecen a este folio.']);
        }

        if ($tickets->pluck('pk_evento_funcion')->unique()->count() > 1) {
            throw ValidationException::withMessages(['boletos' => 'Elige boletos de una sola función.']);
        }

        foreach ($tickets as $ticket) {
            if ($reason = $this->relocation->blockedReason($ticket)) {
                throw ValidationException::withMessages(['boletos' => "Boleto {$ticket->pk_evento_funcion_boleto}: {$reason}"]);
            }
        }

        $this->put($evento, [
            'purchase' => $compra,
            'function' => (int) $tickets->first()->pk_evento_funcion,
            'tickets' => $tickets->pluck('pk_evento_funcion_boleto')->all(),
            'destination' => null,
        ]);

        return redirect()->route('admin.tickets.relocate.seats', $evento);
    }

    public function seats(SeatPickerProps $props, int $evento): Response|RedirectResponse
    {
        $event = $this->event($evento);
        $flow = $this->flow($evento);

        if ($flow === null) {
            return redirect()->route('admin.tickets.index', $evento);
        }

        $this->holds->releaseAll();
        $count = count($flow['tickets']);
        $picker = $props->for($event);
        $picker['functions'] = collect($picker['functions'])->where('id', $flow['function'])->values();

        return Inertia::render('BoxOffice/Shared/PickSeats', $picker + [
            'title' => 'Reubicar boletos',
            'submitRoute' => 'admin.tickets.relocate.seats.store',
            'stageRoute' => 'admin.tickets.relocate.stage',
            'cancelRoute' => 'admin.tickets.relocate.tickets',
            'cancelParams' => ['evento' => $evento, 'compra' => $flow['purchase']],
            'submitLabel' => 'Revisar reubicación',
            'maxTickets' => $count,
            'note' => $count === 1
                ? 'Elige el asiento nuevo del boleto. La función no cambia.'
                : "Elige {$count} asientos nuevos en una misma zona; se asignan en orden a los boletos. La función no cambia.",
        ]);
    }

    public function storeSeats(PickSeatsRequest $request, SeatSelectionResolver $resolver, int $evento): RedirectResponse
    {
        $event = $this->event($evento);
        $flow = $this->flow($evento);

        if ($flow === null) {
            return redirect()->route('admin.tickets.index', $evento);
        }

        if ((int) $request->validated('funcion') !== $flow['function']) {
            throw ValidationException::withMessages(['funcion' => 'La reubicación es dentro de la misma función.']);
        }

        $resolved = $resolver->resolve($event, $flow['function'], $request->validated());
        $seats = $resolved['seats'];

        if (array_intersect($seats, array_keys(StageTables::wholeTables($resolved['section']))) !== []) {
            throw ValidationException::withMessages(['asientos' => 'Las mesas completas no se pueden usar para reubicar; elige asientos sueltos.']);
        }

        if (count($seats) !== count($flow['tickets'])) {
            throw ValidationException::withMessages(['asientos' => 'Elige '.count($flow['tickets']).' asientos, uno por cada boleto a reubicar.']);
        }

        $this->holds->claim($evento, $flow['function'], [$resolved]);

        sort($seats, SORT_NATURAL);
        $flow['destination'] = [
            'locality' => $resolved['locality']->pk_evento_localidad,
            'capacity' => $resolved['section']['capacity'],
            'seats' => $seats,
        ];
        $this->put($evento, $flow);

        return redirect()->route('admin.tickets.relocate.confirm', $evento);
    }

    public function confirm(int $evento): Response|RedirectResponse
    {
        $event = $this->event($evento);
        $flow = $this->flow($evento);

        if ($flow === null) {
            return redirect()->route('admin.tickets.index', $evento);
        }

        if ($flow['destination'] === null) {
            return redirect()->route('admin.tickets.relocate.seats', $evento);
        }

        $tickets = $this->chosenTickets($flow);
        $locality = EventosLocalidades::query()->findOrFail($flow['destination']['locality']);
        $names = EventosLocalidades::query()->whereKey($tickets->pluck('pk_evento_localidad')->unique())->pluck('evento_localidad', 'pk_evento_localidad');
        $function = EventoFuncionVista::query()->find($flow['function']);

        return Inertia::render('Admin/Tickets/Relocate/Confirm', [
            'event' => SeatPickerProps::event($event),
            'purchase' => $flow['purchase'],
            'function' => $function ? "{$function->fecha_natural} a las {$function->hora_natural} h" : null,
            'newPrice' => (float) $locality->precio,
            'moves' => $tickets->values()->map(fn (EventosFuncionesBoletos $ticket, int $index) => [
                'id' => $ticket->pk_evento_funcion_boleto,
                'courtesy' => (bool) $ticket->cortesia,
                'price' => (float) $ticket->precio,
                'from' => ['locality' => $names->get($ticket->pk_evento_localidad), 'seat' => $this->seatLabel($ticket->asiento)],
                'to' => ['locality' => $locality->evento_localidad, 'seat' => $this->seatLabel($flow['destination']['seats'][$index])],
            ]),
        ]);
    }

    public function store(Request $request, int $evento): RedirectResponse
    {
        $this->event($evento);
        $flow = $this->flow($evento);

        if ($flow === null || $flow['destination'] === null) {
            return redirect()->route('admin.tickets.index', $evento);
        }

        $validated = $request->validate([
            'precio' => ['required', Rule::in([TicketRelocation::KEEP_PRICE, TicketRelocation::NEW_PRICE])],
            'motivo' => ['required', 'string', 'min:3', 'max:255'],
            'acepto' => ['accepted'],
        ], ['acepto.accepted' => 'Confirma la reubicación.'], ['precio' => 'precio', 'motivo' => 'motivo']);

        try {
            $changes = $this->relocation->relocate(
                $evento,
                $flow['function'],
                $this->chosenTickets($flow),
                $flow['destination']['locality'],
                $flow['destination']['capacity'],
                $flow['destination']['seats'],
                $validated['precio'],
                $validated['motivo'],
                $request->user(),
            );
        } catch (SeatsUnavailableException $exception) {
            $flow['destination'] = null;
            $this->put($evento, $flow);

            return redirect()->route('admin.tickets.relocate.seats', $evento)->with('error', $exception->getMessage());
        }

        $this->store->forgetValue($this->key($evento));
        $difference = round(array_sum(array_column($changes, 'diferencia')), 2);
        $count = count($changes);
        $message = ($count === 1 ? 'Se reubicó 1 boleto' : "Se reubicaron {$count} boletos")
            .($difference != 0.0 ? '. Diferencia registrada: $'.number_format($difference, 2) : '')
            .'. Ya se pueden reimprimir.';

        return redirect()
            ->route('admin.tickets.index', ['evento' => $evento, 'buscar' => $flow['purchase']])
            ->with('success', $message);
    }

    /**
     * @return Collection<int, EventosFuncionesBoletos>
     */
    private function chosenTickets(array $flow): Collection
    {
        $tickets = EventosFuncionesBoletos::query()->whereKey($flow['tickets'])->get()->keyBy('pk_evento_funcion_boleto');

        return collect($flow['tickets'])->map(fn (int $id) => $tickets->get($id))->filter()->values();
    }

    private function seatLabel(?string $seat): ?string
    {
        return $seat === null || str_starts_with($seat, 'NA_NA') ? null : $seat;
    }

    private function flow(int $evento): ?array
    {
        $flow = $this->store->value($this->key($evento));

        return is_array($flow) ? $flow : null;
    }

    private function put(int $evento, array $flow): void
    {
        $this->store->putValue($this->key($evento), $flow);
    }

    private function key(int $evento): string
    {
        return "event.{$evento}";
    }

    private function event(int $eventId): EventoVista
    {
        Gate::authorize(BoxOfficeAbilities::EVENT, $eventId);

        return $this->catalog->event($eventId);
    }
}
