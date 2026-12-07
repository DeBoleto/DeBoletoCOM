<?php

namespace App\Modules\Events\Models;

use App\Modules\Shared\Models\LegacyModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ruta de una distancia de la carrera (5K, 10K…): su trazo de una vuelta y
 * sus marcadores. La capturan deboletoadmin y DeBoleto Organizer.
 *
 * @property int $pk_evento_ruta
 * @property int $pk_evento
 * @property int|null $pk_evento_localidad
 * @property string $nombre
 * @property int $vueltas
 * @property string $color
 * @property int $distancia_m
 * @property array|null $trazo
 * @property array|null $puntos
 * @property int $orden
 * @property bool $eliminado
 */
class EventosRutas extends LegacyModel
{
    protected $table = 'eventos_rutas';

    protected $primaryKey = 'pk_evento_ruta';

    protected function casts(): array
    {
        return [
            'pk_evento' => 'integer',
            'pk_evento_localidad' => 'integer',
            'vueltas' => 'integer',
            'distancia_m' => 'integer',
            'trazo' => 'array',
            'puntos' => 'array',
            'orden' => 'integer',
            'eliminado' => 'boolean',
        ];
    }

    public function evento(): BelongsTo
    {
        return $this->belongsTo(Eventos::class, 'pk_evento', 'pk_evento');
    }
}
