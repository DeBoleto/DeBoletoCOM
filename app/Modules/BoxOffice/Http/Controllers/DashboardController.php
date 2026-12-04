<?php

namespace App\Modules\BoxOffice\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BoxOffice\Queries\DashboardQuery;
use App\Modules\BoxOffice\Services\MenuBuilder;
use App\Modules\BoxOffice\Support\EventImage;
use App\Modules\Events\Models\EventosCategorias;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Secciones del menú que dan acceso al Excel de participantes de carreras.
     */
    private const PARTICIPANTS_SECTIONS = ['reportes-por-categoria', 'reportes'];

    /** @var list<int>|null */
    private ?array $raceCategories = null;

    public function __invoke(Request $request, DashboardQuery $query, MenuBuilder $menu): Response
    {
        $user = $request->user();
        $events = $query->events($user);
        $eventIds = $events->pluck('pk_evento')->map(fn ($id) => (int) $id)->all();

        return Inertia::render('BoxOffice/Dashboard', [
            'events' => $events->map(fn ($event) => $this->present($event))->values(),
            'history' => Inertia::defer(fn () => $query->events($user, past: true)->map(fn ($event) => $this->present($event))->values()),
            'balances' => Inertia::defer(fn () => $query->balances($eventIds)),
            'canSeePayments' => $user->hasPrivilege((int) config('boxoffice.privileges.payments_report')),
            'canExportParticipants' => ! config('boxoffice.enforce_menu_privileges', true)
                || array_intersect(self::PARTICIPANTS_SECTIONS, $menu->sectionsFor($user)) !== [],
        ]);
    }

    private function isRace(object $event): bool
    {
        $this->raceCategories ??= EventosCategorias::query()->carreras()->pluck('pk_evento_categoria')->map(fn ($id) => (int) $id)->all();

        return in_array((int) ($event->pk_evento_categoria ?? 0), $this->raceCategories, true);
    }

    private function present(object $event): array
    {
        return [
            'id' => (int) $event->pk_evento,
            'name' => $event->evento,
            'image' => EventImage::url($event->imagen),
            'venue' => $event->direccion ?: $event->escenario,
            'city' => $event->ciudad,
            'state' => $event->estado,
            'date' => $event->inicio_fecha ? substr((string) $event->inicio_fecha, 0, 10) : null,
            'race' => $this->isRace($event),
        ];
    }
}
