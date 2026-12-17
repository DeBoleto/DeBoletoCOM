<?php

namespace App\Modules\Checkout\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BoxOffice\Exceptions\SeatsUnavailableException;
use App\Modules\Checkout\Exceptions\CheckoutException;
use App\Modules\Checkout\Http\CheckoutPresenter;
use App\Modules\Checkout\Http\Requests\PayRequest;
use App\Modules\Checkout\Http\Requests\QuoteRequest;
use App\Modules\Checkout\Services\PaymentProcessor;
use App\Modules\Checkout\Services\PendingPurchaseWriter;
use App\Modules\Checkout\Services\PurchaseFinalizer;
use App\Modules\Checkout\Services\QuoteCalculator;
use App\Modules\Checkout\Services\QuoteOptions;
use App\Modules\Checkout\Services\SelectionBuilder;
use App\Modules\Checkout\Services\StripeFees;
use App\Modules\Checkout\Services\WebCatalog;
use App\Modules\Checkout\Support\CardFailures;
use App\Modules\Checkout\Support\TestCharge;
use App\Modules\Checkout\Support\WebCart;
use App\Modules\Checkout\Support\WebCartStore;
use App\Modules\Checkout\Support\WhatsAppDelivery;
use App\Modules\Checkout\Tracking\MetaTracker;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Paso de pago: resumen con opciones (meses, Ticket Defender, código), cobro
 * con tarjeta (3D Secure) o SPEI y regreso desde el banco.
 */
class PaymentController extends Controller
{
    public function __construct(
        private readonly WebCatalog $catalog,
        private readonly WebCartStore $carts,
        private readonly QuoteCalculator $quotes,
        private readonly CardFailures $failures,
        private readonly StripeFees $stripeFees,
    ) {}

    public function show(Request $request, PaymentProcessor $payments, PaymentGateway $gateway, SelectionBuilder $selections, int $evento): Response|RedirectResponse
    {
        $event = $this->catalog->event($evento);
        $cart = $this->carts->get($evento);
        $customer = $this->customer();

        $stripeCancelled = $request->query('stripe') === 'cancelado';

        if ($stripeCancelled && $customer !== null && $paid = $this->settlePreviousAttempt($request, $payments, $evento)) {
            return $paid;
        }

        if ($cart === null || $customer === null) {
            return $this->backToSeats($event, $cart, $customer === null ? null : 'Elige tus boletos para continuar.');
        }

        if ($cart->isExpired()) {
            return $this->backToSeats($event, $cart, 'Se terminó el tiempo para pagar y tus asientos se liberaron. Elígelos de nuevo.');
        }

        $eventRow = $this->catalog->eventRow($evento);
        // Después de los intentos rechazados la tarjeta se cobra en Stripe: el total ya
        // viene con su comisión y sin meses sin intereses.
        $viaStripe = $this->viaStripe($customer->pk_usuario, $evento);
        $quote = $viaStripe
            ? $this->quotes->quote($this->stripeFees->apply($cart, $event), $eventRow, new QuoteOptions(stripe: true))
            : $this->quotes->quote($cart, $eventRow);

        try {
            $selections->ensureCanPurchase($event, $customer);
            $blocked = null;
        } catch (CheckoutException $exception) {
            $blocked = $exception->getMessage();
        }

        return Inertia::render('Checkout/Payment', [
            'event' => CheckoutPresenter::event($event),
            'function' => CheckoutPresenter::function($this->catalog->openFunction($evento, $cart->selection->functionId)),
            'quote' => $quote->toArray(),
            'promotionText' => $cart->selection->appliedPromotionText(),
            'options' => [
                'installments' => $this->quotes->installmentPlans($eventRow, $quote->total()),
                'defender' => $this->quotes->offersDefender($eventRow),
                'defenderRate' => (float) config('checkout.defender_rate'),
            ],
            'savedCards' => $payments->savedCards($customer),
            'openpay' => $gateway->publicConfig(),
            'heldUntil' => $cart->heldUntil,
            'transferEnabled' => (bool) config('checkout.transfer_enabled'),
            'stripeAvailable' => $viaStripe,
            'notice' => $stripeCancelled ? 'No se completó el pago. Puedes intentarlo de nuevo.' : null,
            'transferHours' => (int) config('checkout.transfer_hours'),
            'whatsapp' => $customer->telefono,
            'whatsappAvailable' => WhatsAppDelivery::allowed($event),
            'blocked' => $blocked,
            'legal' => ['terms' => config('checkout.terms_url') ?: route('legal.terms'), 'privacy' => config('checkout.privacy_url') ?: route('legal.privacy'), 'defender' => route('legal.defender')],
            'seatsUrl' => route('checkout.map', ['evento' => $event->pk_evento, 'function' => $cart->selection->functionId]),
        ]);
    }

    public function quote(QuoteRequest $request, int $evento): JsonResponse
    {
        $event = $this->catalog->event($evento);
        $cart = $this->carts->get($evento);

        abort_if($cart === null || $this->customer() === null, 409, 'Tu selección expiró. Elige tus boletos de nuevo.');

        try {
            $options = $request->options(WhatsAppDelivery::allowed($event));
            $quote = $this->quotes->quote($options->stripe ? $this->stripeFees->apply($cart, $event) : $cart, $this->catalog->eventRow($evento), $options);
        } catch (CheckoutException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['cupon' => [$exception->getMessage()]]], 422);
        }

        return response()->json(['quote' => $quote->toArray()]);
    }

    public function pay(PayRequest $request, PaymentProcessor $payments, int $evento): HttpResponse
    {
        $event = $this->catalog->event($evento);
        $cart = $this->carts->get($evento);
        $customer = $this->customer();

        if ($cart === null || $customer === null || $cart->isExpired()) {
            return $this->backToSeats($event, $cart, 'Se terminó el tiempo para pagar. Elige tus boletos de nuevo.');
        }

        $viaStripe = $this->viaStripe($customer->pk_usuario, $evento);

        if ($request->paysWithStripe() && ! $viaStripe) {
            return back()->with('error', 'Esta forma de pago no está disponible para esta compra.');
        }

        // Cumplidos los intentos, la tarjeta ya no se cobra en OpenPay sino en Stripe.
        if ($viaStripe && $request->validated('metodo') === 'card') {
            return back()->with('error', 'Actualizamos el total de tu compra. Revísalo y vuelve a pagar.');
        }

        $lock = Cache::lock("checkout:pay:{$customer->pk_usuario}:{$evento}", 90);

        if (! $lock->get()) {
            return back()->with('error', 'Tu pago se está procesando. Espera un momento.');
        }

        try {
            if ($paid = $this->settlePreviousAttempt($request, $payments, $evento)) {
                return $paid;
            }

            $options = $request->options(WhatsAppDelivery::allowed($event));
            $cart = $options->stripe ? $this->stripeFees->apply($cart, $event) : $cart;
            $quote = $this->quotes->quote($cart, $this->catalog->eventRow($evento), $options);

            app(MetaTracker::class)->rememberContext($customer->pk_usuario, $evento);

            $result = $payments->pay(
                $cart, $quote, $event, $customer, $request->payment(), $this->carts->owner(), route('checkout.return'),
            );
        } catch (PaymentException $exception) {
            if ($request->validated('metodo') === 'card') {
                $this->failures->record($customer->pk_usuario, $evento);
            }

            return back()->with('error', $exception->getMessage());
        } catch (CheckoutException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (SeatsUnavailableException $exception) {
            $this->carts->forget($evento);

            return $this->backToSeats($event, null, $exception->getMessage());
        } finally {
            $lock->release();
        }

        $request->session()->put($this->attemptKey($evento), $result->purchase->codigo);

        if ($request->validated('metodo') === 'card' && ! TestCharge::appliesTo($customer)) {
            app(MetaTracker::class)->track($evento, 'AddPaymentInfo', [
                'currency' => 'MXN',
                'value' => round($quote->total(), 2),
                'num_items' => count($quote->lines),
            ], sourceUrl: route('checkout.payment', $evento));
        }

        if ($result->needsRedirect()) {
            return Inertia::location((string) $result->redirectUrl);
        }

        $this->carts->forget($evento);

        return redirect()->route('checkout.complete', $result->purchase->codigo);
    }

    /**
     * El banco regresa aquí después del 3D Secure con ?id={cargo}. El estado se
     * consulta a la pasarela: el parámetro solo indica qué cargo revisar.
     */
    public function return(Request $request, PaymentProcessor $payments, PurchaseFinalizer $finalizer): RedirectResponse
    {
        $chargeId = (string) $request->query('id', '');
        abort_unless(preg_match('/^[A-Za-z0-9]{6,64}$/', $chargeId) === 1, 404);

        $purchase = EventosCompras::query()
            ->where('pk_openpay', $chargeId)
            ->whereIn('pk_evento_compra_tipo', PaymentType::Web->codes())
            ->first();

        abort_if($purchase === null || ($finalizer->snapshot($purchase)['source'] ?? null) !== PendingPurchaseWriter::SOURCE, 404);

        $customer = $this->customer();

        if ($customer !== null && $customer->pk_usuario !== $purchase->pk_usuario) {
            abort(404);
        }

        try {
            $charge = $payments->sync($purchase);
        } catch (PaymentException) {
            $charge = null;
        }

        if ($customer === null) {
            return redirect()->route('home')->with('success', 'Recibimos la respuesta de tu banco. Te enviaremos tus boletos por correo en cuanto se confirme el pago.');
        }

        if ($charge?->isPaid()) {
            $this->carts->forget($purchase->pk_evento);

            return redirect()->route('checkout.complete', $purchase->codigo);
        }

        if ($charge?->status->isFinalFailure()) {
            $this->failures->record($purchase->pk_usuario, $purchase->pk_evento);

            if ($this->carts->get($purchase->pk_evento) !== null) {
                return redirect()->route('checkout.payment', $purchase->pk_evento)
                    ->with('error', 'Tu banco no autorizó el pago. Revisa los datos o intenta con otra tarjeta.');
            }
        }

        return redirect()->route('checkout.complete', $purchase->codigo);
    }

    /**
     * Stripe regresa aquí al terminar con ?session_id={sesión}. El estado se
     * consulta a Stripe; el parámetro solo indica qué sesión revisar.
     */
    public function stripeReturn(Request $request, PaymentProcessor $payments): RedirectResponse
    {
        $sessionId = (string) $request->query('session_id', '');
        abort_unless(preg_match('/^cs_[A-Za-z0-9_]{6,250}$/', $sessionId) === 1, 404);

        $purchase = EventosCompras::query()
            ->where('pk_stripe', $sessionId)
            ->whereIn('pk_evento_compra_tipo', PaymentType::Web->codes())
            ->first();

        $customer = $this->customer();

        abort_if($purchase === null || ($customer !== null && $customer->pk_usuario !== $purchase->pk_usuario), 404);

        try {
            $charge = $payments->sync($purchase);
        } catch (PaymentException) {
            $charge = null;
        }

        if ($customer === null) {
            return redirect()->route('home')->with('success', 'Recibimos tu pago. Te enviaremos tus boletos por correo en cuanto se confirme.');
        }

        if ($charge?->isPaid()) {
            $this->carts->forget($purchase->pk_evento);
        }

        return redirect()->route('checkout.complete', $purchase->codigo);
    }

    /**
     * OpenPay rechazó la tarjeta en el navegador (al tokenizarla): cuenta como
     * intento fallido para ofrecer Stripe.
     */
    public function cardFailed(int $evento): JsonResponse
    {
        $customer = $this->customer();

        abort_if($customer === null || $this->carts->get($evento) === null, 409);

        $this->failures->record($customer->pk_usuario, $evento);

        return response()->json(['stripeAvailable' => $this->viaStripe($customer->pk_usuario, $evento)]);
    }

    /**
     * Si el cliente vuelve a pagar (por ejemplo, regresó del 3D Secure sin
     * terminar), el intento anterior se revisa: si ya se cobró se muestra; si
     * no, se libera para no bloquear sus propios asientos.
     */
    private function settlePreviousAttempt(Request $request, PaymentProcessor $payments, int $eventId): ?RedirectResponse
    {
        $code = $request->session()->pull($this->attemptKey($eventId));
        $previous = $code ? EventosCompras::query()->where('codigo', $code)->first() : null;

        if ($previous === null || $previous->status() !== PurchaseStatus::AwaitingPayment) {
            return null;
        }

        if ($previous->pk_openpay || $previous->pk_stripe) {
            try {
                if ($payments->sync($previous)->isPaid()) {
                    $this->carts->forget($eventId);

                    return redirect()->route('checkout.complete', $previous->codigo);
                }
            } catch (PaymentException) {
                // Sin respuesta de la pasarela: se libera y la tarea programada concilia el cargo.
            }
        }

        $payments->abandon($previous);

        return null;
    }

    private function backToSeats(EventoVista $event, ?WebCart $cart, ?string $message): RedirectResponse
    {
        $redirect = redirect()->route('checkout.map', array_filter([
            'evento' => $event->pk_evento,
            'function' => $cart?->selection->functionId,
        ]));

        return $message ? $redirect->with('error', $message) : $redirect;
    }

    private function attemptKey(int $eventId): string
    {
        return "checkout.web.attempt.{$eventId}";
    }

    private function customer(): ?Usuarios
    {
        $customer = Auth::guard('customer')->user();

        return $customer instanceof Usuarios ? $customer : null;
    }

    /**
     * Cumplidos los intentos rechazados, la tarjeta se cobra en Stripe (si se puede cobrar ahí).
     */
    private function viaStripe(int $customerId, int $eventId): bool
    {
        return $this->failures->stripeAvailable($customerId, $eventId) && $this->stripeFees->available();
    }
}
