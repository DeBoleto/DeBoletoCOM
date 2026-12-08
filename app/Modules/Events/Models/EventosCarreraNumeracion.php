<?php

namespace App\Modules\Events\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Rango de números de corredor de una carrera: numero_inicial..numero_final
 * (numero_final NULL = sin límite). Los rangos se llenan en orden de
 * numero_inicial (ver RaceNumbers); los captura deboletoadmin
 * (docs/sql/eventos_carrera_numeracion.sql).
 *
 * @property int $pk_evento_carrera_numeracion
 * @property int $pk_evento
 * @property int $numero_inicial
 * @property int|null $numero_final
 */
class EventosCarreraNumeracion extends Model
{
    public $timestamps = false;

    protected $table = 'eventos_carrera_numeracion';

    protected $primaryKey = 'pk_evento_carrera_numeracion';

    protected function casts(): array
    {
        return [
            'pk_evento' => 'integer',
            'numero_inicial' => 'integer',
            'numero_final' => 'integer',
            'eliminado' => 'integer',
        ];
    }
}
