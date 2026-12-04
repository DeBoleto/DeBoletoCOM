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
 * Apertura y cierre de la caja del cajero de taquilla.
 */
class CashRegisterController extends Controller
{
    public function __construct(private readonly CashRegister $registers) {}

    public function create(Request $request): Response|RedirectResponse
    {
        if ($this->registers->current($request->user()) !== null) {
            return redirect()->route('boxoffice.cash.show');
        }

        return Inertia::render('BoxOffice/CashRegister/Open', [
            'cashier' => $this->person($request->user()),
            'lastClosed' => CajaApertura::query()
                ->activas()
                ->where('pk_usuario', $request->user()->pk_usuario)
                ->where('estatus', CajaApertura::STATUS_CLOSED)
                ->latest('cierre_fecha')
                ->value('pk_caja_apertura'),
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

        return $this->render($register);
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

    public function closed(Request $request, CashCutReview $review, int $apertura): Response
    {
        $register = CajaApertura::query()->activas()->where('estatus', CajaApertura::STATUS_CLOSED)->findOrFail($apertura);
        $user = $request->user();

        abort_unless(
            $register->pk_usuario === $user->pk_usuario || $register->revision_pk_usuario === $user->pk_usuario || $review->canReview($user),
            403,
        );

        return $this->render($register);
    }

    private function render(CajaApertura $register): Response
    {
        $register->loadMissing(['cajero', 'revisor']);
        $summary = $this->registers->summary($register);

        return Inertia::render('BoxOffice/CashRegister/Show', [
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
                'difference' => $register->diferencia,
                'cashier' => $this->person($register->cajero),
                'review' => [
                    'status' => (int) $register->revision_estatus,
                    'label' => $register->reviewLabel(),
                    'by' => $register->revisor ? $this->person($register->revisor) : null,
                    'at' => $register->revision_fecha?->format('d/m/Y H:i'),
                    'observation' => $register->revision_observacion,
                ],
            ],
            'purchases' => $summary['purchases']->values(),
            'totals' => $summary['totals'],
        ]);
    }

    private function person(?Usuarios $user): ?array
    {
        return $user === null ? null : ['name' => $user->nombreCompleto() ?: $user->correo, 'email' => $user->correo];
    }
}
