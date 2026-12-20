<?php

namespace App\Modules\Dashboard\Services;

use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Boletos vendidos de todos los eventos en un día o un rango de fechas, con
 * las columnas y cálculos del CSV "BOLETOS_POR_DIA" de deboletox
 * (BoletosDashboardController::ExcelBoletosByDates).
 */
class DailySalesCsv
{
    public const COLUMNS = [
        'Folio', 'Evento', 'Zona', 'Asiento', 'Precio', 'Comision', 'Comision Tarjeta', 'Total_Compra',
        'Folio_Compra', 'Fecha_Compra', 'Usuario', 'Correo_Usuario', 'Compra_tipo', 'Tipo_Boleto', 'Comentario',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(Carbon $from, Carbon $to): array
    {
        return DB::table('eventos_funciones_boletos as b')
            ->join('eventos_localidades as l', 'l.pk_evento_localidad', '=', 'b.pk_evento_localidad')
            ->join('eventos as e', 'e.pk_evento', '=', 'b.pk_evento')
            ->join('eventos_compras as c', 'c.pk_evento_compra', '=', 'b.pk_evento_compra')
            ->join('eventos_compras_tipos as t', 't.pk_evento_compra_tipo', '=', 'c.pk_evento_compra_tipo')
            ->leftJoin('usuarios as u', 'u.pk_usuario', '=', 'b.creacion_pk_usuario')
            ->leftJoin('eventos_localidades_especiales as s', 's.pk_evento_localidad_especiales', '=', 'b.pk_evento_localidad_especiales')
            ->where('b.ocultar', 0)
            ->where('b.pk_evento_funcion_boleto_status', '!=', TicketStatus::Transferred->value)
            ->where('b.creacion_fecha', '>=', $from->copy()->startOfDay()->toDateTimeString())
            ->where('b.creacion_fecha', '<', $to->copy()->addDay()->startOfDay()->toDateTimeString())
            ->orderBy('b.pk_evento_funcion_boleto')
            ->get([
                'b.pk_evento_funcion_boleto', 'e.evento', 'e.pk_evento_comision_tipo', 'l.evento_localidad',
                'l.comision', 'b.precio', 'b.asiento', 'b.cortesia', 'b.comision_deboleto', 'b.comision_servicio',
                'b.pk_evento_localidad_especiales', 's.comision as comision_especial', 'c.pk_evento_compra', 'c.comentario',
                'c.pk_evento_compra_tipo', 't.evento_compra_tipo', 'b.creacion_fecha', 'u.nombre', 'u.apellido_paterno',
                'u.apellido_materno', 'u.correo',
            ])
            ->map(function ($ticket) {
                $commission = $this->commission($ticket);
                $terminal = (int) $ticket->pk_evento_compra_tipo === PaymentType::Terminal->value;
                $card = $terminal ? (float) $ticket->comision_servicio : 0.0;
                $courtesy = (int) $ticket->cortesia === 1;

                return array_combine(self::COLUMNS, [
                    (int) $ticket->pk_evento_funcion_boleto,
                    $ticket->evento,
                    $ticket->evento_localidad,
                    $ticket->asiento,
                    $ticket->precio,
                    $courtesy ? '0' : number_format($commission, 2, '.', ','),
                    $terminal ? number_format($card, 2, '.', ',') : '',
                    $courtesy ? '0' : number_format((float) $ticket->precio + $commission + $card, 2, '.', ','),
                    (int) $ticket->pk_evento_compra,
                    $ticket->creacion_fecha,
                    sprintf('%s %s %s', $ticket->nombre, $ticket->apellido_paterno, $ticket->apellido_materno),
                    $ticket->correo,
                    PaymentType::displayName((int) $ticket->pk_evento_compra_tipo, $ticket->evento_compra_tipo),
                    $courtesy ? 'Cortesia' : 'Venta',
                    $ticket->comentario,
                ]);
            })
            ->all();
    }

    /**
     * Comisión DeBoleto del boleto: la guardada en el boleto o, si no hay, la
     * calculada con el tipo de comisión del evento como en deboletox.
     */
    private function commission(object $ticket): float
    {
        if ((float) $ticket->comision_deboleto > 0) {
            return (float) $ticket->comision_deboleto;
        }

        return match ((int) $ticket->pk_evento_comision_tipo) {
            1, 3 => (float) $ticket->precio * ((float) $ticket->comision / 100),
            2 => $ticket->pk_evento_localidad_especiales ? (float) ($ticket->comision_especial ?? 0) : (float) $ticket->comision,
            4 => (float) $ticket->comision,
            default => 0.0,
        };
    }
}
