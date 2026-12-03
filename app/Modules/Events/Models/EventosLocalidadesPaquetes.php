<?php

namespace App\Modules\Events\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Promoción por paquete: `boletos` boletos de la zona cuestan juntos
 * `precio_total` y los que sobran van a precio normal. Sin zona
 * (pk_evento_localidad NULL) aplica a cada zona del evento por separado; la
 * captura deboletoadmin (docs/sql/eventos_localidades_paquetes.sql).
 *
 * @property int $pk_evento_localidad_paquete
 * @property int $pk_evento
 * @property int|null $pk_evento_localidad
 * @property int $boletos
 * @property float $precio_total
 * @property int $canal
 */
class EventosLocalidadesPaquetes extends Model
{
    public const CHANNEL_WEB = 1;

    public const CHANNEL_BOX_OFFICE = 2;

    public const CHANNEL_BOTH = 3;

    public $timestamps = false;

    protected $table = 'eventos_localidades_paquetes';

    protected $primaryKey = 'pk_evento_localidad_paquete';

    protected function casts(): array
    {
        return [
            'pk_evento' => 'integer',
            'pk_evento_localidad' => 'integer',
            'boletos' => 'integer',
            'precio_total' => 'float',
            'canal' => 'integer',
            'fecha_inicio' => 'datetime',
            'fecha_fin' => 'datetime',
            'eliminado' => 'integer',
        ];
    }

    public function localidad(): BelongsTo
    {
        return $this->belongsTo(EventosLocalidades::class, 'pk_evento_localidad', 'pk_evento_localidad');
    }
}
