<?php

namespace App\Modules\BoxOffice\Queries;

use App\Modules\BoxOffice\Queries\Concerns\JoinsTransferOrigin;
use App\Modules\Checkout\Services\RaceRegistration;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Agregados por evento para los reportes generales y detallados.
 * Una sola consulta sustituye las decenas de COUNT() por localidad de legacy.
 */
class EventReportQuery
{
    use JoinsTransferOrigin;

    /**
     * Boletos agrupados por función, localidad, precio, estatus y cortesía.
     *
     * @param  bool  $defenderOnly  Solo compras con total_defender > 0 (reportes "TD").
     */
    public function ticketAggregates(int $eventId, bool $defenderOnly = false): Collection
    {
        return DB::table('eventos_funciones_boletos as b')
            ->join('eventos_compras as c', 'c.pk_evento_compra', '=', 'b.pk_evento_compra')
            ->tap(fn (Builder $query) => $this->withTransferOrigin($query))
            ->where('b.pk_evento', $eventId)
            ->where('b.ocultar', 0)
            ->where('b.pk_evento_funcion_boleto_status', '!=', TicketStatus::Transferred->value)
            ->when($defenderOnly, fn (Builder $query) => $this->withDefender($query))
            ->groupBy('b.pk_evento_funcion', 'b.pk_evento_localidad', 'b.precio', 'b.pk_evento_funcion_boleto_status', 'b.cortesia')
            ->select(['b.pk_evento_funcion', 'b.pk_evento_localidad', 'b.precio', 'b.pk_evento_funcion_boleto_status', 'b.cortesia'])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(b.precio) as amount')
            ->selectRaw('SUM(b.comision_deboleto) as service_fee')
            ->selectRaw('SUM(b.comision_servicio) as payment_fee')
            ->selectRaw('SUM(CASE WHEN c.pk_evento_compra_tipo IN (?, ?) THEN 1 ELSE 0 END) as web_tickets', PaymentType::Web->codes())
            ->selectRaw('COUNT(DISTINCT CASE WHEN c.pk_evento_compra_tipo IN (?, ?) THEN COALESCE(tr.pk_evento_compra_origen, c.pk_evento_compra) END) as web_purchases', PaymentType::Web->codes())
            ->get()
            ->map(function ($row) {
                foreach (['pk_evento_funcion', 'pk_evento_localidad', 'pk_evento_funcion_boleto_status', 'cortesia', 'total', 'web_tickets', 'web_purchases'] as $key) {
                    $row->{$key} = (int) $row->{$key};
                }
                foreach (['precio', 'amount', 'service_fee', 'payment_fee'] as $key) {
                    $row->{$key} = (float) $row->{$key};
                }

                return $row;
            });
    }

    /**
     * Pagos registrados al organizador.
     */
    public function payments(int $eventId): Collection
    {
        return DB::table('gastos')
            ->where('id_evento', $eventId)
            ->orderBy('fecha')
            ->get(['descripcion', 'monto', 'motivo', 'fecha', 'comentarios'])
            ->map(fn ($row) => [
                'description' => $row->descripcion,
                'amount' => (float) $row->monto,
                'reason' => match ((int) $row->motivo) {
                    1 => 'Pago a organizador por transferencia',
                    2 => 'Pago a organizador en efectivo',
                    3 => 'Orden de pago',
                    default => 'Pago en boletos',
                },
                'date' => $row->fecha ? Carbon::parse($row->fecha)->format('d/m/Y') : null,
                'comments' => $row->comentarios,
            ]);
    }

    /**
     * Compras web con envío por WhatsApp, por función y localidad.
     */
    public function whatsappSales(int $eventId): Collection
    {
        return DB::table('eventos_funciones_boletos as b')
            ->join('eventos_localidades as l', 'l.pk_evento_localidad', '=', 'b.pk_evento_localidad')
            ->join('eventos_compras as c', 'c.pk_evento_compra', '=', 'b.pk_evento_compra')
            ->whereIn('c.pk_evento_compra_tipo', PaymentType::Web->codes())
            ->where('b.pk_evento', $eventId)
            ->groupBy('b.pk_evento_funcion', 'l.evento_localidad')
            ->select(['b.pk_evento_funcion', 'l.evento_localidad'])
            ->selectRaw('COUNT(DISTINCT b.pk_evento_compra) as purchases')
            ->selectRaw('COUNT(b.pk_evento_funcion_boleto) as tickets')
            ->get();
    }

    /**
     * Boletos de estacionamiento vendidos por localidad del boleto principal.
     */
    public function parking(int $eventId): Collection
    {
        return DB::table('eventos_estacionamiento_boleto as e')
            ->join('eventos_compras as c', 'c.pk_evento_compra', '=', 'e.pk_evento_compra')
            ->join('eventos_funciones_boletos as b', 'b.pk_evento_compra', '=', 'c.pk_evento_compra')
            ->join('eventos_localidades as l', 'l.pk_evento_localidad', '=', 'b.pk_evento_localidad')
            ->where('e.pk_evento', $eventId)
            ->groupBy('l.pk_evento_localidad', 'l.evento_localidad')
            ->orderBy('l.pk_evento_localidad')
            ->select('l.evento_localidad')
            ->selectRaw('COUNT(DISTINCT e.pk_eventos_estacionamiento_boleto) as total')
            ->get();
    }

    public function parkingTotal(int $eventId): int
    {
        return DB::table('eventos_estacionamiento_boleto')->where('pk_evento', $eventId)->count();
    }

    /**
     * Ventas de un día por forma de pago, una fila por compra y asiento.
     */
    public function dailySales(int $eventId, Carbon $day, bool $percentageCommission): Collection
    {
        $commission = $percentageCommission
            ? '((b.precio * l.comision) / 100) * COUNT(l.pk_evento_localidad)'
            : 'l.comision * COUNT(l.pk_evento_localidad)';

        return DB::table('eventos_compras as c')
            ->join('eventos_funciones_boletos as b', 'b.pk_evento_compra', '=', 'c.pk_evento_compra')
            ->join('eventos_localidades as l', 'l.pk_evento_localidad', '=', 'b.pk_evento_localidad')
            ->where('c.pk_evento', $eventId)
            ->where('c.pk_evento_compra_tipo', '!=', PaymentType::Courtesy->value)
            ->where('c.creacion_fecha', '>=', $day->copy()->startOfDay()->toDateTimeString())
            ->where('c.creacion_fecha', '<', $day->copy()->addDay()->startOfDay()->toDateTimeString())
            ->groupBy('c.pk_evento_compra', 'c.pk_evento_compra_tipo', 'c.creacion_fecha', 'b.asiento', 'b.pk_evento_localidad', 'l.evento_localidad', 'l.comision', 'b.precio')
            ->orderBy('c.creacion_fecha')
            ->select(['c.pk_evento_compra', 'c.pk_evento_compra_tipo', 'c.creacion_fecha', 'b.asiento', 'b.pk_evento_localidad', 'l.evento_localidad'])
            ->selectRaw('COUNT(l.pk_evento_localidad) as tickets')
            ->selectRaw('b.precio * COUNT(l.pk_evento_localidad) as amount')
            ->selectRaw("{$commission} as commission")
            ->get();
    }

    /**
     * Boletos vendidos (pagados, sin cortesías) por zona, de toda la venta.
     */
    public function salesByLocality(int $eventId): Collection
    {
        return $this->soldTickets($eventId)
            ->groupBy('l.evento_localidad')
            ->select('l.evento_localidad as locality')
            ->selectRaw('COUNT(*) as tickets')
            ->selectRaw('SUM(b.precio) as amount')
            ->orderByDesc('tickets')
            ->get();
    }

    /**
     * Boletos vendidos por día de compra y zona desde `$from`.
     */
    public function dailySalesByLocality(int $eventId, Carbon $from): Collection
    {
        return $this->soldTickets($eventId)
            ->join('eventos_compras as c', 'c.pk_evento_compra', '=', 'b.pk_evento_compra')
            ->where('c.creacion_fecha', '>=', $from->toDateTimeString())
            ->groupByRaw('DATE(c.creacion_fecha), l.evento_localidad')
            ->selectRaw('DATE(c.creacion_fecha) as day')
            ->addSelect('l.evento_localidad as locality')
            ->selectRaw('COUNT(*) as tickets')
            ->selectRaw('SUM(b.precio) as amount')
            ->get();
    }

    private function soldTickets(int $eventId): Builder
    {
        return DB::table('eventos_funciones_boletos as b')
            ->join('eventos_localidades as l', 'l.pk_evento_localidad', '=', 'b.pk_evento_localidad')
            ->where('b.pk_evento', $eventId)
            ->where('b.ocultar', 0)
            ->where('b.cortesia', 0)
            ->where('b.pk_evento_funcion_boleto_status', TicketStatus::Issued->value);
    }

    /**
     * Accesos registrados por localidad en una función.
     */
    public function entries(int $eventId, int $functionId): Collection
    {
        return DB::table('eventos_contador_boletos as e')
            ->join('eventos_funciones_boletos as b', 'b.pk_evento_funcion_boleto', '=', 'e.pk_evento_funcion_boleto')
            ->join('eventos_localidades as l', 'l.pk_evento_localidad', '=', 'b.pk_evento_localidad')
            ->where('e.pk_evento', $eventId)
            ->where('e.pk_evento_funcion', $functionId)
            ->groupBy('l.evento_localidad')
            ->select('l.evento_localidad as locality')
            ->selectRaw('COUNT(e.pk_evento_funcion_boleto) as total')
            ->get();
    }

    /**
     * Boletos pagados y no disponibles (sin cortesías) por localidad, para aforo.
     *
     * @return Collection<int, int> pk_evento_localidad => boletos
     */
    public function occupancy(int $eventId): Collection
    {
        return DB::table('eventos_funciones_boletos')
            ->where('pk_evento', $eventId)
            ->whereIn('pk_evento_funcion_boleto_status', [2, 3])
            ->where('cortesia', 0)
            ->groupBy('pk_evento_localidad')
            ->selectRaw('pk_evento_localidad, COUNT(*) as total')
            ->pluck('total', 'pk_evento_localidad')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * Registro de participantes de carreras con los boletos aún sin registrar y, si el evento
     * tiene cuestionario de registro, sus preguntas y las respuestas de cada corredor.
     * Solo boletos emitidos (estatus 2): los pendientes de pago (4) no son participantes.
     */
    public function raceParticipants(int $eventId, ?Carbon $from, ?Carbon $to): array
    {
        $registered = DB::table('evento_boleto_carrera as r')
            ->join('eventos_compras as c', 'c.pk_evento_compra', '=', 'r.pk_evento_compra')
            ->join('eventos_funciones_boletos as b', 'b.pk_evento_funcion_boleto', '=', 'r.pk_evento_funcion_boleto')
            ->join('eventos_localidades as l', 'l.pk_evento_localidad', '=', 'b.pk_evento_localidad')
            ->where('c.pk_evento', $eventId)
            ->where('b.pk_evento_funcion_boleto_status', TicketStatus::Issued->value)
            ->when($from, fn (Builder $query) => $query->where('r.creacion_fecha', '>=', $from->copy()->startOfDay()->toDateTimeString()))
            ->when($to, fn (Builder $query) => $query->where('r.creacion_fecha', '<', $to->copy()->addDay()->startOfDay()->toDateTimeString()))
            ->select([
                'r.pk_evento_boleto_carrera', 'r.pk_evento_funcion_boleto', 'l.pk_evento_localidad', 'l.evento_localidad', 'r.num_participante',
                'r.nombre', 'r.correo', 'r.telefono', 'r.creacion_fecha', 'r.fecha_nacimiento', 'r.talla',
                'r.tipo_sangre', 'r.tipo_extra', 'r.tipo_extrab', 'r.genero', 'r.discapacidad',
                'r.nombre_emergencia', 'r.telefono_emergencia',
            ])
            ->distinct()
            ->get();

        $pending = DB::table('eventos_funciones_boletos as b')
            ->join('eventos_localidades as l', 'l.pk_evento_localidad', '=', 'b.pk_evento_localidad')
            ->where('b.pk_evento', $eventId)
            ->where('b.pk_evento_funcion_boleto_status', TicketStatus::Issued->value)
            ->whereNotExists(fn (Builder $query) => $query->from('evento_boleto_carrera as r')
                ->whereColumn('r.pk_evento_funcion_boleto', 'b.pk_evento_funcion_boleto'))
            ->orderBy('b.pk_evento_funcion_boleto')
            ->get(['b.pk_evento_funcion_boleto', 'l.evento_localidad']);

        $answers = $this->raceAnswers($registered->pluck('pk_evento_boleto_carrera')->filter()->map(fn ($id) => (int) $id)->all());

        return [
            'registered' => $registered,
            'pending' => $pending,
            'questions' => $answers === [] ? [] : $this->raceQuestions($eventId, collect($answers)->flatMap(fn (array $byQuestion) => array_keys($byQuestion))->unique()->all()),
            'answers' => $answers,
        ];
    }

    /**
     * Respuestas del cuestionario de registro (evento_boleto_carrera_respuestas, las guardan la
     * compra en línea y la taquilla) por registro y pregunta: [pk_evento_boleto_carrera => [pk_evento_cuestionario_pregunta => texto]].
     *
     * @param  list<int>  $registrationIds
     * @return array<int, array<int, string>>
     */
    private function raceAnswers(array $registrationIds): array
    {
        $answers = [];

        foreach (array_chunk($registrationIds, 1000) as $chunk) {
            DB::table('evento_boleto_carrera_respuestas')
                ->whereIn('pk_evento_boleto_carrera', $chunk)
                ->orderBy('pk_evento_boleto_carrera_respuesta')
                ->get(['pk_evento_boleto_carrera', 'pk_evento_cuestionario_pregunta', 'respuesta'])
                ->each(function ($row) use (&$answers) {
                    $answers[(int) $row->pk_evento_boleto_carrera][(int) $row->pk_evento_cuestionario_pregunta] = (string) $row->respuesta;
                });
        }

        return $answers;
    }

    /**
     * Preguntas del cuestionario del evento en su orden (las vigentes y las ya quitadas que
     * tienen respuestas), con la columna fija de evento_boleto_carrera que también la guarda.
     *
     * @param  list<int>  $answered
     * @return list<array{id: int, label: string, column: string|null}>
     */
    private function raceQuestions(int $eventId, array $answered): array
    {
        $registration = app(RaceRegistration::class);

        return DB::table('eventos_cuestionarios_preguntas as q')
            ->join('cuestionarios_preguntas as p', 'p.pk_cuestionario_pregunta', '=', 'q.pk_cuestionario_pregunta')
            ->where('q.pk_evento', $eventId)
            ->where(fn (Builder $query) => $query->where('q.eliminado', 0)->orWhereIn('q.pk_evento_cuestionario_pregunta', $answered))
            ->orderBy('q.orden')
            ->orderBy('q.pk_evento_cuestionario_pregunta')
            ->get(['q.pk_evento_cuestionario_pregunta', 'p.pregunta'])
            ->map(fn ($question) => [
                'id' => (int) $question->pk_evento_cuestionario_pregunta,
                'label' => trim((string) $question->pregunta),
                'column' => $registration->column((string) $question->pregunta),
            ])
            ->values()
            ->all();
    }

    /**
     * "Desglose de Ventas" del reporte detallado (deboletox): boletos pagados
     * entregados y su monto por función y tipo de venta.
     */
    public function salesByType(int $eventId, bool $defenderOnly = false): Collection
    {
        return DB::table('eventos_funciones_boletos as b')
            ->join('eventos_compras as c', 'c.pk_evento_compra', '=', 'b.pk_evento_compra')
            ->where('b.pk_evento', $eventId)
            ->where('b.ocultar', 0)
            ->where('b.cortesia', 0)
            ->tap(fn (Builder $query) => $this->withTransferOrigin($query))
            ->where('b.pk_evento_funcion_boleto_status', TicketStatus::Issued->value)
            ->where('c.estatus', 0)
            ->when($defenderOnly, fn (Builder $query) => $this->withDefender($query))
            ->groupBy('b.pk_evento_funcion', 'c.pk_evento_compra_tipo')
            ->select(['b.pk_evento_funcion', 'c.pk_evento_compra_tipo'])
            ->selectRaw('COUNT(*) as tickets')
            ->selectRaw('SUM(b.precio) as amount')
            ->get();
    }

    /**
     * Compras web pendientes de pago (transferencia / SPEI) por función:
     * boletos apartados y monto por cobrar.
     */
    public function pendingWebPayments(int $eventId, bool $defenderOnly = false): Collection
    {
        $tickets = DB::table('eventos_funciones_boletos')
            ->selectRaw('pk_evento_compra, COUNT(*) as tickets')
            ->where('pk_evento', $eventId)
            ->where('cortesia', 0)
            ->groupBy('pk_evento_compra');

        return DB::table('eventos_compras as c')
            ->leftJoinSub($tickets, 't', 't.pk_evento_compra', '=', 'c.pk_evento_compra')
            ->where('c.pk_evento', $eventId)
            ->whereIn('c.pk_evento_compra_tipo', PaymentType::Web->codes())
            ->where('c.estatus', 4)
            ->when($defenderOnly, fn (Builder $query) => $query->where('c.total_defender', '>', 0))
            ->groupBy('c.pk_evento_funcion')
            ->select('c.pk_evento_funcion')
            ->selectRaw('COALESCE(SUM(t.tickets), 0) as tickets')
            ->selectRaw('COALESCE(SUM(c.total_compra), 0) as amount')
            ->get();
    }

    /**
     * "Desglose de Comisiones" (deboletox): comisión DeBoleto y de terminal de
     * las compras con boletos entregados, y comisión de pago en línea de las
     * compras pagadas, por función. Cada compra cuenta una vez.
     */
    public function commissionTotals(int $eventId, bool $defenderOnly = false): Collection
    {
        $issued = DB::table('eventos_funciones_boletos')
            ->select('pk_evento_compra')
            ->where('pk_evento', $eventId)
            ->where('ocultar', 0)
            ->whereIn('pk_evento_funcion_boleto_status', [TicketStatus::Issued->value, TicketStatus::Transferred->value]);

        $purchases = DB::table('eventos_compras as c')
            ->where('c.pk_evento', $eventId)
            ->when($defenderOnly, fn (Builder $query) => $query->where('c.total_defender', '>', 0));

        $withTickets = (clone $purchases)
            ->whereIn('c.pk_evento_compra', $issued)
            ->groupBy('c.pk_evento_funcion')
            ->select('c.pk_evento_funcion')
            ->selectRaw('COALESCE(SUM(c.total_comision_aplicacion), 0) as service')
            ->selectRaw('COALESCE(SUM(c.total_comision_tarjeta), 0) as card')
            ->get()
            ->keyBy('pk_evento_funcion');

        $online = (clone $purchases)
            ->whereIn('c.estatus', PurchaseStatus::moneyStatuses())
            ->groupBy('c.pk_evento_funcion')
            ->select('c.pk_evento_funcion')
            ->selectRaw('COALESCE(SUM(c.total_comision_pago_linea), 0) as online')
            ->pluck('online', 'pk_evento_funcion');

        return $withTickets->keys()->merge($online->keys())->unique()->mapWithKeys(fn ($function) => [(int) $function => [
            'service' => (float) ($withTickets->get($function)->service ?? 0),
            'card' => (float) ($withTickets->get($function)->card ?? 0),
            'online' => (float) ($online->get($function) ?? 0),
        ]]);
    }

    /**
     * Ticket Defender cobrado por función, localidad y precio: suma de
     * total_defender de las compras con boletos entregados en esa línea.
     */
    public function defenderTotals(int $eventId): Collection
    {
        $lines = DB::table('eventos_funciones_boletos as b')
            ->join('eventos_compras as c', 'c.pk_evento_compra', '=', 'b.pk_evento_compra')
            ->tap(fn (Builder $query) => $this->withTransferOrigin($query))
            ->where('b.pk_evento', $eventId)
            ->where('b.cortesia', 0)
            ->where('b.pk_evento_funcion_boleto_status', TicketStatus::Issued->value)
            ->tap(fn (Builder $query) => $this->withDefender($query))
            ->distinct()
            ->select(['b.pk_evento_funcion', 'b.pk_evento_localidad', 'b.precio'])
            ->selectRaw('COALESCE(tr.pk_evento_compra_origen, c.pk_evento_compra) as pk_evento_compra')
            ->selectRaw('COALESCE(co.total_defender, c.total_defender) as total_defender');

        return DB::query()->fromSub($lines, 'd')
            ->groupBy('pk_evento_funcion', 'pk_evento_localidad', 'precio')
            ->select(['pk_evento_funcion', 'pk_evento_localidad', 'precio'])
            ->selectRaw('SUM(total_defender) as defender')
            ->get();
    }
}
