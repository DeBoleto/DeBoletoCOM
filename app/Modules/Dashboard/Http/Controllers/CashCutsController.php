<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BoxOffice\Models\CajaApertura;
use App\Modules\BoxOffice\Services\CashRegister\CashCutReview;
use App\Modules\BoxOffice\Services\CashRegister\CashRegister;
use App\Modules\BoxOffice\Support\Money;
use App\Modules\Shared\Models\LegacyModel;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cortes de caja de taquilla por día o rango: revisión con visto bueno u
 * observación.
 */
class CashCutsController extends Controller
{
    private const STATUSES = [
        'pendiente' => CajaApertura::REVIEW_PENDING,
        'visto-bueno' => CajaApertura::REVIEW_APPROVED,
        'observacion' => CajaApertura::REVIEW_OBSERVED,
    ];

    /**
     * Fecha con la que se filtra el periodo => columna. Por omisión el cierre: una caja abierta
     * hoy y cerrada mañana cuenta en el día en que se cerró.
     */
    private const DATE_COLUMNS = [
        'cierre' => 'cierre_fecha',
        'apertura' => 'apertura_fecha',
    ];

    public function __construct(
        private readonly CashRegister $registers,
        private readonly CashCutReview $review,
    ) {}

    public function index(Request $request): Response
    {
        $zone = LegacyModel::legacyTimezone();
        $today = Carbon::now($zone)->toDateString();

        $validated = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'cajero' => ['nullable', 'integer'],
            'estado' => ['nullable', 'in:abierta,'.implode(',', array_keys(self::STATUSES))],
            'fecha' => ['nullable', 'in:'.implode(',', array_keys(self::DATE_COLUMNS))],
        ]);
        $dateFilter = $validated['fecha'] ?? 'cierre';
        $dateColumn = self::DATE_COLUMNS[$dateFilter];

        $from = Carbon::createFromFormat('Y-m-d', $validated['desde'] ?? $today, $zone)->startOfDay();
        $to = Carbon::createFromFormat('Y-m-d', $validated['hasta'] ?? $from->toDateString(), $zone)->endOfDay();
        abort_if($from->diffInDays($to) > 92, 422, 'El rango no puede ser mayor a tres meses.');

        $inRange = CajaApertura::query()
            ->activas()
            ->with(['cajero', 'revisor'])
            ->whereBetween($dateColumn, [$from->toDateTimeString(), $to->toDateTimeString()])
            ->orderByDesc($dateColumn)
            ->get();

        $status = $validated['estado'] ?? null;
        $registers = $inRange
            ->when(isset($validated['cajero']), fn ($items) => $items->where('pk_usuario', (int) $validated['cajero']))
            ->when($status === 'abierta', fn ($items) => $items->filter->isOpen())
            ->when($status !== null && $status !== 'abierta', fn ($items) => $items
                ->reject->isOpen()
                ->where('revision_estatus', self::STATUSES[$status]))
            ->values();

        $rows = $registers->map(fn (CajaApertura $register) => $this->row($register));
        $closed = $rows->where('open', false);

        return Inertia::render('Admin/CashCuts/Index', [
            'cuts' => $rows->values(),
            'summary' => [
                'cuts' => $rows->count(),
                'open' => $rows->where('open', true)->count(),
                'pending' => $closed->where('review.status', CajaApertura::REVIEW_PENDING)->count(),
                'observed' => $closed->where('review.status', CajaApertura::REVIEW_OBSERVED)->count(),
                'cash' => Money::round($rows->sum('cash')),
                'terminal' => Money::round($rows->sum('terminal')),
                'transfer' => Money::round($rows->sum('transfer')),
                'sales' => Money::round($rows->sum('sales')),
                'difference' => Money::round($closed->sum('difference')),
            ],
            'cashiers' => $inRange->pluck('cajero')->filter()->unique('pk_usuario')
                ->map(fn (Usuarios $user) => ['id' => $user->pk_usuario, 'name' => $this->name($user)])
                ->sortBy('name')->values(),
            'filters' => [
                'desde' => $from->toDateString(),
                'hasta' => $to->toDateString(),
                'cajero' => isset($validated['cajero']) ? (int) $validated['cajero'] : null,
                'estado' => $status,
                'fecha' => $dateFilter,
                'hoy' => $today,
            ],
        ]);
    }

    public function show(Request $request, int $apertura): Response
    {
        $register = CajaApertura::query()->activas()->with(['cajero', 'revisor'])->findOrFail($apertura);
        $summary = $this->registers->summary($register);

        return Inertia::render('Admin/CashCuts/Show', [
            'cut' => $this->row($register, $summary['totals']) + [
                'openingComment' => $register->comentario_apertura,
                'closingComment' => $register->comentario_cierre,
                'canReview' => ! $register->isOpen() && $register->pk_usuario !== $request->user()->pk_usuario,
                'ownCut' => $register->pk_usuario === $request->user()->pk_usuario,
            ],
            'purchases' => $summary['purchases']->values(),
            'totals' => $summary['totals'],
        ]);
    }

    public function approve(Request $request, int $apertura): RedirectResponse
    {
        $validated = $request->validate(['comentario' => ['nullable', 'string', 'max:1000']]);

        $this->review->approve($this->closedRegister($apertura), $request->user(), $validated['comentario'] ?? null);

        return back()->with('success', "Diste el visto bueno al corte {$apertura}.");
    }

    public function observe(Request $request, int $apertura): RedirectResponse
    {
        $validated = $request->validate(
            ['observacion' => ['required', 'string', 'min:3', 'max:1000']],
            [],
            ['observacion' => 'observación'],
        );

        $this->review->observe($this->closedRegister($apertura), $request->user(), $validated['observacion']);

        return back()->with('success', "Se guardó la observación del corte {$apertura}.");
    }

    private function closedRegister(int $id): CajaApertura
    {
        return CajaApertura::query()->activas()->findOrFail($id);
    }

    /**
     * @param  array<string, float|int>|null  $totals
     * @return array<string, mixed>
     */
    private function row(CajaApertura $register, ?array $totals = null): array
    {
        $open = $register->isOpen();

        if ($open && $totals === null) {
            $totals = $this->registers->summary($register)['totals'];
        }

        return [
            'id' => $register->pk_caja_apertura,
            'name' => $register->caja,
            'open' => $open,
            'cashier' => $register->cajero ? ['id' => $register->cajero->pk_usuario, 'name' => $this->name($register->cajero), 'email' => $register->cajero->correo] : null,
            'openedAt' => $register->apertura_fecha?->format('d/m/Y H:i'),
            'closedAt' => $register->cierre_fecha?->format('d/m/Y H:i'),
            'opening' => (float) $register->monto_apertura,
            'purchases' => (int) ($open ? $totals['purchases'] : $register->total_compras),
            'tickets' => (int) ($open ? $totals['tickets'] : $register->total_boletos),
            'cash' => (float) ($open ? $totals['cash'] : $register->total_efectivo),
            'terminal' => (float) ($open ? $totals['terminal'] : $register->total_terminal),
            'transfer' => (float) ($open ? $totals['transfer'] : $register->total_transferencia),
            'sales' => (float) ($open ? $totals['sales'] : $register->total_ventas),
            'expectedCash' => (float) ($open ? $totals['expectedCash'] : $register->efectivo_esperado),
            'counted' => $open ? null : (float) $register->efectivo_contado,
            'difference' => $open ? null : (float) $register->diferencia,
            'review' => [
                'status' => (int) $register->revision_estatus,
                'label' => $open ? 'Caja abierta' : $register->reviewLabel(),
                'by' => $register->revisor ? $this->name($register->revisor) : null,
                'at' => $register->revision_fecha?->format('d/m/Y H:i'),
                'observation' => $register->revision_observacion,
                'answer' => $register->respuesta_cajero,
                'answeredAt' => $register->respuesta_fecha?->format('d/m/Y H:i'),
            ],
        ];
    }

    private function name(Usuarios $user): string
    {
        return $user->nombreCompleto() ?: (string) $user->correo;
    }
}
