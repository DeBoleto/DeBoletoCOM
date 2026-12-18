<?php

namespace App\Modules\Checkout\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Cada boleto de un traspaso: el original y, al aceptarse, el boleto nuevo.
 */
class BoletoTraspasoDetalle extends Model
{
    public $timestamps = false;

    protected $table = 'boletos_traspasos_detalle';

    protected $primaryKey = 'pk_boleto_traspaso_detalle';

    protected $guarded = ['pk_boleto_traspaso_detalle'];

    protected function casts(): array
    {
        return [
            'pk_boleto_traspaso' => 'integer',
            'pk_evento_funcion_boleto_origen' => 'integer',
            'pk_evento_funcion_boleto_destino' => 'integer',
        ];
    }
}
