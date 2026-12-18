<?php

namespace App\Modules\BoxOffice\Queries\Concerns;

use Illuminate\Database\Query\Builder;

/**
 * La compra nueva de un traspaso de boletos va en $0: para contar compras y
 * Ticket Defender se toma su compra de origen (alias co), y COALESCE elige el
 * origen cuando existe.
 */
trait JoinsTransferOrigin
{
    private function withTransferOrigin(Builder $query): void
    {
        $query->leftJoin('boletos_traspasos as tr', 'tr.pk_evento_compra_destino', '=', 'c.pk_evento_compra')
            ->leftJoin('eventos_compras as co', 'co.pk_evento_compra', '=', 'tr.pk_evento_compra_origen');
    }

    private function withDefender(Builder $query): void
    {
        $query->whereRaw('COALESCE(co.total_defender, c.total_defender) > 0');
    }
}
