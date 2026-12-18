<?php

namespace App\Modules\BoxOffice\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BoxOffice\Exceptions\SeatsUnavailableException;
use App\Modules\BoxOffice\Http\Requests\ConfirmSaleRequest;
use App\Modules\BoxOffice\Http\Requests\SelectTicketsRequest;
use App\Modules\BoxOffice\Policies\BoxOfficeAbilities;
use App\Modules\BoxOffice\Services\CashRegister\CashRegister;
use App\Modules\BoxOffice\Services\Checkout\BoxOfficeCoupon;
use App\Modules\BoxOffice\Services\Checkout\BoxOfficeSeatHolds;
use App\Modules\BoxOffice\Services\Checkout\CheckoutState;
use App\Modules\BoxOffice\Services\Checkout\CheckoutStore;
use App\Modules\BoxOffice\Services\Checkout\ConfirmationGuard;
use App\Modules\BoxOffice\Services\Checkout\PurchaseService;
use App\Modules\BoxOffice\Services\Checkout\SaleCatalog;
use App\Modules\BoxOffice\Services\Checkout\SeatSelectionResolver;
use App\Modules\BoxOffice\Services\Checkout\SectionsStateBuilder;
use App\Modules\BoxOffice\Services\Checkout\TicketLine;
use App\Modules\BoxOffice\Services\Checkout\TicketPricing;
use App\Modules\BoxOffice\Services\Customers\PurchaseCustomer;
use App\Modules\BoxOffice\Support\EventImage;
use App\Modules\Checkout\Exceptions\CheckoutException;
use App\Modules\Checkout\Services\RaceRegistration;
use App\Modules\Events\Models\Eventos;
use App\Modules\Events\Models\EventosLocalidades;
use App\Modules\Events\Models\EventosLocalidadesEspeciales;
use App\Modules\Events\Models\Views\EventoFuncionVista;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Events\Support\EventPromotions;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Asistente de venta de taquilla: selección con el cobro en un modal → venta
 * registrada.
 */
class CheckoutController extends Controller
{
    public function __construct(
        private readonly SaleCatalog $catalog,
        private readonly CheckoutStore $store,
        private readonly SectionsStateBuilder $sections,
        private readonly BoxOfficeSeatHolds $holds,
        private readonly RaceRegistration $race,
    ) {}

    public function start(int $evento): RedirectResponse
    {
        $this->sellableEvent($evento);
        $this->store->forget($evento);
        $this->holds->releaseAll();

        return redirect()->route('boxoffice.tickets.checkout.selection', $evento);
    }

    public function selection(Request $request, EventPromotions $promotions, TicketPricing $pricing, int $evento): Response
    {
        $event = $this->sellableEvent($evento);
        $localities = $this->catalog->localities($evento);
        $byQuantity = $event->sellsWithoutSeatMap();
        $state = $this->store->get($evento);
        $openPayment = $this->pullOpenPayment($evento);

        return Inertia::render('BoxOffice/Tickets/Checkout/Selection', [
            'event' => $this->presentEvent($event) + [
                'mode' => $byQuantity ? 'quantities' : 'map',
                'promotion' => in_array($event->pk_evento, config('boxoffice.rules.promotion_disabled_events'), true) ? 0 : (int) $event->promocion,
            ],
            'functions' => $this->catalog->functions($evento)->map(fn (EventoFuncionVista $function) => [
                'id' => $function->pk_evento_funcion,
                'date' => $function->fecha_natural,
                'time' => $function->hora_natural,
            ])->values(),
            'localities' => $localities->map(fn (EventosLocalidades $locality) => [
                'id' => $locality->pk_evento_localidad,
                'name' => $locality->evento_localidad,
                'price' => $locality->precio,
                'capacity' => $locality->capacidad,
                'promotion' => (int) $locality->promocion,
                'package' => $pricing->package($event, $locality, PaymentType::Cash)?->toArray(),
                'specials' => $locality->especiales->map(fn (EventosLocalidadesEspeciales $special) => [
                    'id' => $special->pk_evento_localidad_especiales,
                    'name' => $special->evento_localidad,
                    'price' => $special->precio,
                ])->values(),
            ])->values(),
            'stage' => $byQuantity ? null : $this->catalog->stage($event, $localities),
            'race' => $event->isRace() ? ['questions' => $this->race->questionnaire($evento)] : null,
            'promotions' => $promotions->forEvent($evento, PaymentType::Cash),
            'paymentTypes' => $this->paymentTypes($request->user()),
            'discounts' => config('boxoffice.allowed_discounts'),
            'extraChair' => $this->extraChair($event),
            'previous' => $state && ! $state->isPurchased() ? [
                'functionId' => $state->functionId,
                'paymentType' => $state->paymentType->value,
                'discount' => $state->discount,
                'coupon' => $state->coupon['code'] ?? null,
            ] : null,
            'payment' => $state && ! $state->isPurchased() && $openPayment
                ? $this->paymentSummary($event, $state)
                : null,
        ]);
    }

    public function storeSelection(SelectTicketsRequest $request, TicketPricing $pricing, SeatSelectionResolver $seats, BoxOfficeCoupon $coupons, int $evento): RedirectResponse
    {
        $event = $this->sellableEvent($evento);
        $functionId = (int) $request->validated('funcion');

        if (! $this->catalog->functionBelongsToEvent($functionId, $evento)) {
            throw ValidationException::withMessages(['funcion' => 'La función no pertenece a este evento.']);
        }

        if ($request->sellsByQuantity()) {
            $this->holds->releaseAll();
        }

        $state = match (true) {
            $request->isRace() => $this->raceState($request, $pricing, $event, $functionId),
            $request->sellsByQuantity() => $this->quantitiesState($request, $pricing, $event, $functionId, (array) $request->validated('cantidades')),
            default => $this->seatMapState($request, $pricing, $seats, $event, $functionId),
        };

        if ($code = $request->couponCode()) {
            try {
                $state = $coupons->apply($state, $code);
            } catch (CheckoutException $exception) {
                throw ValidationException::withMessages(['codigo' => $exception->getMessage()]);
            }
        }

        $this->store->put($state);
        $this->store->putValue($this->openPaymentKey($evento), true);

        return redirect()->route('boxoffice.tickets.checkout.selection', $evento);
    }

    public function summary(int $evento): RedirectResponse
    {
        $this->sellableEvent($evento);
        $state = $this->store->get($evento);

        if ($state?->isPurchased()) {
            return redirect()->route('boxoffice.tickets.checkout.complete', $evento);
        }

        if ($state !== null) {
            $this->store->putValue($this->openPaymentKey($evento), true);
        }

        return redirect()->route('boxoffice.tickets.checkout.selection', $evento);
    }

    public function confirm(ConfirmSaleRequest $request, PurchaseService $purchases, PurchaseCustomer $customers, ConfirmationGuard $guard, CashRegister $registers, int $evento): RedirectResponse
    {
        $event = $this->sellableEvent($evento);
        $state = $this->store->get($evento);

        if ($state === null) {
            return redirect()->route('boxoffice.tickets.checkout.selection', $evento);
        }

        if ($state->isPurchased()) {
            return redirect()->route('boxoffice.tickets.checkout.complete', $evento);
        }

        $register = $registers->current($request->user());

        if ($register === null) {
            return redirect()->route('boxoffice.cash.open')->with('error', 'Abre tu caja para vender boletos.');
        }

        if ($request->skipsCustomer() && ! $this->isToday($state->functionId)) {
            throw ValidationException::withMessages(['telefono' => 'Solo se pueden omitir los datos del cliente en funciones de hoy.']);
        }

        try {
            $purchaseId = $guard->once(
                "{$request->user()->pk_usuario}:sale:{$evento}:{$request->validated('token')}",
                fn () => DB::transaction(function () use ($purchases, $customers, $registers, $register, $state, $event, $request) {
                    $purchase = $purchases->purchase($state, $event, $request->user());
                    $registers->attach($register, $purchase);

                    if (! $request->skipsCustomer()) {
                        $customers->assign($purchase, $request->customer());
                    }

                    return $purchase->pk_evento_compra;
                }),
            );
        } catch (SeatsUnavailableException $exception) {
            return redirect()
                ->route('boxoffice.tickets.checkout.selection', $evento)
                ->with('error', $exception->getMessage());
        }

        if ($purchaseId === ConfirmationGuard::IN_PROGRESS) {
            return back()->with('error', 'La venta ya se está registrando. Espera un momento.');
        }

        $this->store->put($state->withPurchase($purchaseId));

        return redirect()->route('boxoffice.tickets.checkout.complete', $evento);
    }

    public function complete(int $evento): Response|RedirectResponse
    {
        $event = $this->sellableEvent($evento);
        $state = $this->store->get($evento);

        if ($state === null || ! $state->isPurchased()) {
            return redirect()->route('boxoffice.tickets.checkout.selection', $evento);
        }

        return Inertia::render('BoxOffice/Tickets/Checkout/Complete', [
            'event' => $this->presentEvent($event),
            'purchaseId' => $state->purchaseId,
            'isBond' => (int) $event->bono === 1,
            'total' => $state->total(),
            'tickets' => count($state->lines),
            'customer' => $this->customerOf($state->purchaseId),
        ]);
    }

    public function finish(Request $request, int $evento): RedirectResponse
    {
        $this->sellableEvent($evento);
        $this->store->forget($evento);
        $this->holds->releaseAll();

        return $request->boolean('otra_venta')
            ? redirect()->route('boxoffice.tickets.checkout.start', $evento)
            : redirect()->route('boxoffice.tickets.index')->with('success', 'Venta finalizada.');
    }

    public function cancel(int $evento): RedirectResponse
    {
        $this->store->forget($evento);
        $this->holds->releaseAll();

        return redirect()->route('boxoffice.tickets.index');
    }

    private function customerOf(int $purchaseId): ?array
    {
        $customerId = EventosCompras::query()->whereKey($purchaseId)->value('pk_usuario');
        $customer = $customerId ? Usuarios::query()->find($customerId) : null;

        return $customer ? [
            'name' => trim("{$customer->nombre} {$customer->apellido_paterno}"),
            'phone' => $customer->telefono,
            'email' => $customer->correo,
        ] : null;
    }

    /**
     * En funciones de hoy (hora de la taquilla) la venta puede quedar a nombre
     * del vendedor sin capturar los datos del cliente.
     */
    private function isToday(int $functionId): bool
    {
        $date = EventoFuncionVista::query()->whereKey($functionId)->value('fecha');
        $timezone = config('boxoffice.timezone', 'America/Mexico_City');

        return $date !== null && Carbon::parse($date, $timezone)->isSameDay(Carbon::now($timezone));
    }

    private function paymentSummary(EventoVista $event, CheckoutState $state): array
    {
        $function = EventoFuncionVista::query()->findOrFail($state->functionId);
        $names = $this->participantNames($event, $state);

        return [
            'function' => ['date' => $function->fecha_natural, 'time' => $function->hora_natural],
            'canSkipCustomer' => $this->isToday($state->functionId),
            'paymentType' => ['value' => $state->paymentType->value, 'label' => $state->paymentType->label()],
            'promotionText' => $state->promotionText,
            'discount' => $state->discount,
            'coupon' => $state->coupon,
            'confirmToken' => (string) Str::uuid(),
            'lines' => array_map(fn (TicketLine $line, int $index) => [
                'label' => $names[$index] ?? ($line->isGeneralAdmission() ? 'Boleto '.($index + 1) : $line->seat),
                'locality' => $line->localityName,
                'type' => $line->specialLocalityName,
                'price' => $line->price,
                'courtesy' => $line->courtesy,
                'package' => $line->package,
            ], $state->lines, array_keys($state->lines)),
            'totals' => [
                'subtotal' => $state->subtotal(),
                'service' => $state->serviceFees(),
                'payment' => $state->paymentFees(),
                'total' => $state->total(),
                'paid' => $state->paidCount(),
                'courtesies' => $state->courtesyCount(),
                'packaged' => $state->packagedCount(),
            ],
        ];
    }

    /**
     * Nombre del participante de cada boleto de una carrera, en el mismo orden
     * en que RaceRegistration los asigna (por zona, en el orden capturado).
     *
     * @return array<int, string>
     */
    private function participantNames(EventoVista $event, CheckoutState $state): array
    {
        if ($state->participants === []) {
            return [];
        }

        $nameQuestion = collect($this->race->questionnaire($event->pk_evento))->firstWhere('field', 'nombre')['id'] ?? null;
        $byLocality = collect($state->participants)->groupBy('locality_id');
        $taken = [];
        $names = [];

        foreach ($state->lines as $index => $line) {
            $position = $taken[$line->localityId] = ($taken[$line->localityId] ?? -1) + 1;
            $participant = $byLocality->get($line->localityId)?->get($position);
            $name = $participant ? collect($participant['answers'])->firstWhere('question_id', $nameQuestion)['value'] ?? null : null;

            if ($name !== null) {
                $names[$index] = $name;
            }
        }

        return $names;
    }

    private function seatMapState(SelectTicketsRequest $request, TicketPricing $pricing, SeatSelectionResolver $resolver, EventoVista $event, int $functionId): CheckoutState
    {
        $max = (int) config('boxoffice.max_tickets_per_sale');
        $resolved = array_map(
            fn (array $section) => $resolver->resolve($event, $functionId, $section) + ['input' => $section],
            $this->sections->requested($request->validated()),
        );

        if (array_sum(array_map(fn (array $section) => count($section['seats']), $resolved)) > $max) {
            throw ValidationException::withMessages(['asientos' => "No puedes vender más de {$max} boletos por venta."]);
        }

        $this->holds->claim($event->pk_evento, $functionId, $resolved);

        $priced = array_map(fn (array $section) => [
            'locality' => $section['locality'],
            'section' => $section['section'],
            'priced' => $pricing->forSeatMap(
                $event,
                $section['locality'],
                $request->paymentType(),
                $section['seats'],
                $request->boolean('promocion'),
                $request->discount(),
                array_map('intval', (array) ($section['input']['especiales'] ?? [])),
                (array) ($section['input']['sillas_extra'] ?? []),
            ),
        ], $resolved);

        return $this->sections->build($event->pk_evento, $functionId, $request->paymentType(), $priced, $request->discount());
    }

    private function raceState(SelectTicketsRequest $request, TicketPricing $pricing, EventoVista $event, int $functionId): CheckoutState
    {
        $participants = $this->race->validate(
            $event->pk_evento,
            (array) $request->validated('participantes'),
            $this->catalog->localities($event->pk_evento)->pluck('pk_evento_localidad')->map(fn ($id) => (int) $id)->all(),
        );

        return $this->quantitiesState($request, $pricing, $event, $functionId, $this->race->quantities($participants), $participants);
    }

    private function quantitiesState(SelectTicketsRequest $request, TicketPricing $pricing, EventoVista $event, int $functionId, array $requested, array $participants = []): CheckoutState
    {
        $localities = $this->catalog->localities($event->pk_evento);
        $quantities = collect($requested)
            ->mapWithKeys(fn ($quantity, $localityId) => [(int) $localityId => (int) $quantity])
            ->only($localities->pluck('pk_evento_localidad')->all())
            ->all();

        $priced = $pricing->forQuantities(
            $event, $localities, $request->paymentType(), $quantities,
            $request->boolean('promocion'), $request->discount(),
        );

        if ($priced->lines === []) {
            throw ValidationException::withMessages(['cantidades' => 'Indica al menos un boleto.']);
        }

        return new CheckoutState(
            $event->pk_evento, $functionId, $request->paymentType(), $priced->lines,
            promotion: $priced->promotion, discount: $request->discount(), promotionText: $priced->promotionText,
            participants: $participants,
        );
    }

    private function sellableEvent(int $eventId): EventoVista
    {
        Gate::authorize(BoxOfficeAbilities::EVENT, $eventId);

        $event = $this->catalog->event($eventId);
        abort_unless(in_array($event->pk_evento_status, [Eventos::STATUS_DRAFT, Eventos::STATUS_PUBLISHED], true), 404);

        return $event;
    }

    private function presentEvent(EventoVista $event): array
    {
        return [
            'id' => $event->pk_evento,
            'name' => $event->evento,
            'image' => EventImage::url($event->imagen),
            'venue' => $event->direccionVisible(),
            'city' => $event->ciudad,
            'state' => $event->estado,
        ];
    }

    private function paymentTypes(Usuarios $user): array
    {
        $canTransfer = $user->hasPrivilege((int) config('boxoffice.privileges.transfer_payment'));

        return collect(PaymentType::boxOffice())
            ->reject(fn (PaymentType $type) => $type === PaymentType::Transfer && ! $canTransfer)
            ->map(fn (PaymentType $type) => ['value' => $type->value, 'label' => $type->label()])
            ->values()
            ->all();
    }

    private function extraChair(EventoVista $event): ?array
    {
        $rule = config('boxoffice.rules.extra_chair');

        if (! in_array($event->pk_evento, $rule['events'], true)) {
            return null;
        }

        return [
            'localities' => $rule['localities'],
            'price' => $rule['price'],
            'commission' => $rule['commission'],
        ];
    }

    /**
     * Abrir el cobro al volver a la selección. Se guarda con la selección y no
     * como aviso de la sesión: una petición del mapa en segundo plano que
     * llegue antes de cargar la página gastaría el aviso y la página se
     * quedaría en la elección de asientos.
     */
    private function pullOpenPayment(int $eventId): bool
    {
        $open = (bool) $this->store->value($this->openPaymentKey($eventId));
        $this->store->forgetValue($this->openPaymentKey($eventId));

        return $open;
    }

    private function openPaymentKey(int $eventId): string
    {
        return "payment.{$eventId}";
    }
}
