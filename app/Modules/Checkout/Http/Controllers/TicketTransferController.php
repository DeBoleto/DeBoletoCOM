<?php

namespace App\Modules\Checkout\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Checkout\Exceptions\TransferException;
use App\Modules\Checkout\Http\Requests\StartTransferRequest;
use App\Modules\Checkout\Models\BoletoTraspaso;
use App\Modules\Checkout\Services\TicketTransfers;
use App\Modules\Events\Models\Views\EventoFuncionVista;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Traspaso de boletos digitales: el dueño envía o cancela desde su boleto
 * digital, y quien recibe abre el enlace y acepta.
 */
class TicketTransferController extends Controller
{
    public function __construct(private readonly TicketTransfers $transfers) {}

    public function store(StartTransferRequest $request, string $codigo): RedirectResponse
    {
        $owner = $this->customer();
        $purchase = EventosCompras::query()->where('codigo', $codigo)->where('pk_usuario', $owner->pk_usuario)->first();
        abort_if($purchase === null, 404);

        try {
            ['transfer' => $transfer] = $this->transfers->start(
                $purchase,
                $owner,
                $request->validated('boletos'),
                $request->validated('correo'),
                $request->validated('telefono'),
            );
        } catch (TransferException $exception) {
            return back()->withErrors(['boletos' => $exception->getMessage()]);
        }

        return back()->with('success', "Enviamos el enlace a {$transfer->maskedDestination()}. Los boletos siguen siendo tuyos hasta que los acepte.");
    }

    public function cancel(int $traspaso): RedirectResponse
    {
        $transfer = BoletoTraspaso::query()->find($traspaso);
        abort_if($transfer === null, 404);

        try {
            $this->transfers->cancel($transfer, $this->customer());
        } catch (TransferException $exception) {
            return back()->withErrors(['traspaso' => $exception->getMessage()]);
        }

        return back()->with('success', 'Cancelaste el traspaso. El enlace ya no funciona.');
    }

    public function resend(int $traspaso): RedirectResponse
    {
        $transfer = BoletoTraspaso::query()->find($traspaso);
        abort_if($transfer === null, 404);

        try {
            $this->transfers->resend($transfer, $this->customer());
        } catch (TransferException $exception) {
            return back()->withErrors(['traspaso' => $exception->getMessage()]);
        }

        return back()->with('success', "Reenviamos el enlace a {$transfer->maskedDestination()}. El enlace anterior ya no funciona.");
    }

    public function show(string $token): Response
    {
        $transfer = $this->transfers->find($token);
        abort_if($transfer === null, 404);

        $origin = EventosCompras::query()->find($transfer->pk_evento_compra_origen);
        $event = EventoVista::query()->find($transfer->pk_evento);
        $function = $origin ? EventoFuncionVista::query()->find($origin->pk_evento_funcion) : null;
        $tickets = EventosFuncionesBoletos::query()
            ->whereKey($transfer->detalles()->pluck('pk_evento_funcion_boleto_origen'))
            ->with('localidad:pk_evento_localidad,evento_localidad')
            ->orderBy('pk_evento_funcion_boleto')
            ->get();

        $customer = Auth::guard('customer')->user();

        return Inertia::render('Checkout/TransferAccept', [
            'token' => $token,
            'status' => $transfer->estatus,
            'session' => match (true) {
                ! $customer instanceof Usuarios => 'guest',
                (int) $customer->pk_usuario === $transfer->pk_usuario_origen => 'sender',
                default => 'customer',
            },
            'sender' => trim((string) Usuarios::query()->find($transfer->pk_usuario_origen)?->nombre) ?: 'Alguien',
            'destination' => $transfer->maskedDestination(),
            'expiresAt' => $transfer->vence_fecha->toIso8601String(),
            'event' => [
                'name' => $event?->evento,
                'date' => $function ? trim($function->fecha_natural.' '.$function->hora_natural) : null,
                'venue' => $event?->escenario ?? null,
            ],
            'tickets' => $tickets->map(fn (EventosFuncionesBoletos $ticket) => [
                'locality' => $ticket->localidad?->evento_localidad,
                'seat' => $ticket->isGeneralAdmission() ? null : $ticket->asiento,
            ])->values()->all(),
        ]);
    }

    /**
     * Pide la sesión del cliente (EnsureCustomer) y, al entrar, vuelve al enlace.
     */
    public function login(string $token): RedirectResponse
    {
        abort_if($this->transfers->find($token) === null, 404);

        return redirect()->route('transfer.show', $token);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $transfer = $this->transfers->find($token);
        abort_if($transfer === null, 404);

        $customer = Auth::guard('customer')->user();

        if (! $customer instanceof Usuarios) {
            return redirect()->route('transfer.login', $token);
        }

        try {
            $purchase = $this->transfers->accept($transfer, $customer, $request->ip(), $request->userAgent());
        } catch (TransferException $exception) {
            return back()->withErrors(['traspaso' => $exception->getMessage()]);
        }

        return redirect()->route('ticket.shared', $purchase->codigo)->with('success', '¡Listo! Estos boletos ya son tuyos.');
    }

    private function customer(): Usuarios
    {
        $customer = Auth::guard('customer')->user();
        abort_unless($customer instanceof Usuarios, 401);

        return $customer;
    }
}
