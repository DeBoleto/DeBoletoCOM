<?php

namespace App\Modules\BoxOffice\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BoxOffice\Http\Requests\CloseCashRegisterRequest;
use App\Modules\BoxOffice\Http\Requests\OpenCashRegisterRequest;
use App\Modules\BoxOffice\Models\CajaApertura;
use App\Modules\BoxOffice\Services\CashRegister\CashCutReview;
use App\Modules\BoxOffice\Services\CashRegister\CashRegister;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Apertura y cierre de la caja del cajero de taquilla. El corte es ciego: el
 * cajero declara el efectivo que tiene sin ver cuánto debería tener; los
 * montos de su corte los ve hasta que un supervisor le da el visto bueno.
 */
class CashRegisterController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly CashRegister $registers,
        private readonly CashCutReview $review,
    ) {}

    public function create(Request $request): Response|RedirectResponse
    {
        if ($this->registers->current($request->user()) !== null) {
            return redirect()->route('boxoffice.cash.show');
        }

        return Inertia::render('BoxOffice/CashRegister/Open', [
            'cashier' => $this->person($request->user()),
        ]);
    }

    public function store(OpenCashRegisterRequest $request): RedirectResponse
    {
        $this->registers->open(
            $request->user(),
            (float) $request->validated('monto_apertura'),
            $request->validated('caja'),
            $request->validated('comentario'),
        );

        return redirect()->route('boxoffice.tickets.index')->with('success', 'Caja abierta. Ya puedes vender boletos.');
    }

    public function show(Request $request): Response|RedirectResponse
    {
        $register = $this->registers->current($request->user());

        if ($register === null) {
            return redirect()->route('boxoffice.cash.open')->with('error', 'No tienes una caja abierta.');
        }

        return $this->render($register, $request->user());
    }

    public function close(CloseCashRegisterRequest $request): RedirectResponse
    {
        $register = $this->registers->current($request->user());

        if ($register === null) {
            return redirect()->route('boxoffice.cash.open')->with('error', 'No tienes una caja abierta.');
        }

        $closed = $this->registers->close($register, (float) $request->validated('efectivo_contado'), $request->validated('comentario'));

        return redirect()->route('boxoffice.cash.closed', $closed->pk_caja_apertura)->with('success', 'Caja cerrada. El corte queda pendiente de revisión.');
    }

    public function closed(Request $request, int $apertura): Response
    {
        $register = CajaApertura::query()->activas()->where('estatus', CajaApertura::STATUS_CLOSED)->findOrFail($apertura);
        $user = $request->user();

        abort_unless(
            $register->pk_usuario === $user->pk_usuario || $register->revision_pk_usuario === $user->pk_usuario || $this->review->canReview($user),
            403,
        );

        return $this->render($register, $user);
    }

    /**
     * El cajero responde la observación de su corte; vuelve a quedar por revisar.
     */
    public function respond(Request $request, int $apertura): RedirectResponse
    {
        $validated = $request->validate(
            ['respuesta' => ['required', 'string', 'min:3', 'max:1000']],
            [],
            ['respuesta' => 'respuesta'],
        );

        $register = CajaApertura::query()->activas()
            ->where('estatus', CajaApertura::STATUS_CLOSED)
            ->where('pk_usuario', $request->user()->pk_usuario)
            ->findOrFail($apertura);

        $this->review->respond($register, $request->user(), $validated['respuesta']);

        return redirect()->route('boxoffice.cash.closed', $apertura)->with('success', 'Enviamos tu respuesta. Tu corte se revisará de nuevo.');
    }

    /**
     * Cortes del cajero, del más reciente al más antiguo. Los montos solo
     * aparecen en los que tienen visto bueno.
     */
    public function index(Request $request): Response
    {
        $cuts = CajaApertura::query()
            ->activas()
            ->where('pk_usuario', $request->user()->pk_usuario)
            ->where('estatus', CajaApertura::STATUS_CLOSED)
            ->latest('cierre_fecha')
            ->latest('pk_caja_apertura')
            ->paginate(self::PER_PAGE)
            ->through(fn (CajaApertura $register) => [
                'id' => $register->pk_caja_apertura,
                'name' => $register->caja,
                'openedAt' => $register->apertura_fecha?->format('d/m/Y H:i'),
                'closedAt' => $register->cierre_fecha?->format('d/m/Y H:i'),
                'countedCash' => $register->efectivo_contado,
                'review' => ['status' => (int) $register->revision_estatus, 'label' => $register->reviewLabel()],
                'result' => $register->isApproved() ? [
                    'sales' => $register->total_ventas,
                    'expectedCash' => $register->efectivo_esperado,
                    'difference' => $register->diferencia,
                ] : null,
            ]);

        return Inertia::render('BoxOffice/CashRegister/Index', [
            'cuts' => $cuts,
            'hasOpenRegister' => $this->registers->current($request->user()) !== null,
        ]);
    }

    /**
     * Los administradores ven todo, también su propia caja; quien puede revisar
     * cortes ve la de los demás. El taquillero ve sus ventas y su corte solo
     * cuando tiene visto bueno.
     */
    private function reveals(CajaApertura $register, Usuarios $viewer): bool
    {
        if ($viewer->isAdministrator()) {
            return true;
        }

        if ($viewer->pk_usuario === $register->pk_usuario) {
            return $register->isApproved();
        }

        return $this->review->canReview($viewer);
    }

    private function render(CajaApertura $register, Usuarios $viewer): Response
    {
        $register->loadMissing(['cajero', 'revisor']);
        $reveal = $this->reveals($register, $viewer);

        // Sin visto bueno el cajero no ve sus ventas (ni compras, ni boletos, ni montos):
        // así no cuadra el efectivo con lo que marca el sistema.
        $summary = $reveal ? $this->registers->summary($register) : null;
        $purchases = $summary ? $summary['purchases']->values() : [];
        $totals = $summary ? $summary['totals'] : (object) [];

        return Inertia::render('BoxOffice/CashRegister/Show', [
            'reveal' => $reveal,
            'register' => [
                'id' => $register->pk_caja_apertura,
                'name' => $register->caja,
                'open' => $register->isOpen(),
                'openedAt' => $register->apertura_fecha?->format('d/m/Y H:i'),
                'closedAt' => $register->cierre_fecha?->format('d/m/Y H:i'),
                'openingAmount' => $register->monto_apertura,
                'openingComment' => $register->comentario_apertura,
                'closingComment' => $register->comentario_cierre,
                'countedCash' => $register->efectivo_contado,
                'difference' => $reveal ? $register->diferencia : null,
                'cashier' => $this->person($register->cajero),
                'review' => [
                    'status' => (int) $register->revision_estatus,
                    'label' => $register->reviewLabel(),
                    'by' => $register->revisor ? $this->person($register->revisor) : null,
                    'at' => $register->revision_fecha?->format('d/m/Y H:i'),
                    'observation' => $register->revision_observacion,
                    'answer' => $register->respuesta_cajero,
                    'answeredAt' => $register->respuesta_fecha?->format('d/m/Y H:i'),
                    'canAnswer' => $register->isObserved() && $register->pk_usuario === $viewer->pk_usuario,
                ],
            ],
            'purchases' => $purchases,
            'totals' => $totals,
        ]);
    }

    private function person(?Usuarios $user): ?array
    {
        return $user === null ? null : ['name' => $user->nombreCompleto() ?: $user->correo, 'email' => $user->correo];
    }
}
