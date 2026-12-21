<?php

namespace App\Modules\BoxOffice\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BoxOffice\Exports\RaceParticipantsExport;
use App\Modules\BoxOffice\Queries\EventReportQuery;
use App\Modules\BoxOffice\Services\Reports\EventReportBuilder;
use App\Modules\BoxOffice\Services\Reports\OrganizerSalesSummary;
use App\Modules\Events\Models\Views\EventoVista;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reportes de un evento que descarga el organizador desde su panel (proyecto
 * organizador) con una liga firmada: el reporte general de ventas (PDF), su
 * resumen en JSON para el tablero de ventas (resumen) y, en carreras, los
 * participantes (Excel). Son los mismos de taquilla. La firma usa
 * ORGANIZER_REPORTS_SECRET, compartido con el organizador, y la liga vence a
 * los pocos minutos.
 */
class OrganizerReportsController extends Controller
{
    public const TYPES = ['general', 'participantes', 'resumen'];

    /** Una liga no puede valer más de esto, aunque la firme el organizador. */
    private const MAX_MINUTES = 15;

    public function __construct(private readonly EventReportBuilder $reports) {}

    public function __invoke(Request $request, EventReportQuery $query, string $tipo, int $evento): Response
    {
        abort_unless(self::authorized($request, $tipo, $evento), 403);

        $event = EventoVista::query()->findOrFail($evento);

        if ($tipo === 'participantes') {
            abort_unless($event->isRace(), 404);
            $data = $query->raceParticipants($event->pk_evento, null, null);

            return Excel::download(
                new RaceParticipantsExport($event->pk_evento, $data['registered'], $data['pending'], $data['questions'], $data['answers']),
                "participantes-{$event->pk_evento}.xlsx",
            );
        }

        if ($tipo === 'resumen') {
            $paid = (float) DB::table('gastos')->where('id_evento', $event->pk_evento)->sum('monto');

            return response()->json(OrganizerSalesSummary::from($event, $this->reports->general($event), $paid));
        }

        return Pdf::loadView('boxoffice.pdf.reports.general', [
            'functions' => $this->reports->general($event),
            'pendingColumns' => in_array($event->pk_evento, config('boxoffice.rules.report_pending_columns_events'), true),
            'title' => 'Reporte general de ventas',
            'event' => $event,
            'period' => null,
            'generatedAt' => Carbon::now(config('boxoffice.timezone')),
        ])->setPaper('letter', 'landscape')->stream("general-{$event->pk_evento}.pdf");
    }

    public static function signature(string $tipo, int $evento, int $expires): string
    {
        return hash_hmac('sha256', "{$tipo}.{$evento}.{$expires}", (string) config('services.organizer.reports_secret'));
    }

    private static function authorized(Request $request, string $tipo, int $evento): bool
    {
        if ((string) config('services.organizer.reports_secret') === '' || ! in_array($tipo, self::TYPES, true)) {
            return false;
        }

        $expires = $request->integer('expires');
        $now = now()->timestamp;

        return $expires >= $now
            && $expires <= $now + self::MAX_MINUTES * 60
            && hash_equals(self::signature($tipo, $evento, $expires), (string) $request->query('signature', ''));
    }
}
