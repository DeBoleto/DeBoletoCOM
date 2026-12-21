<?php

namespace App\Modules\Events\Models\Views;

use App\Modules\Events\Models\EventosCategorias;
use App\Modules\Events\Support\EventLocation;
use App\Modules\Shared\Models\ReadOnlyViewModel;

/**
 * Vista `view_eventos`: evento con recinto, ciudad, estado, XML del mapa y
 * textos de boleto ya resueltos.
 *
 * @property int $pk_evento
 * @property string $evento
 * @property string|null $imagen
 * @property string|null $imagen_boleto
 * @property string|null $titulo_boleto
 * @property string|null $subtitulo_boleto
 * @property string $escenario
 * @property string|null $direccion
 * @property string|null $direccion_evento
 * @property string $ciudad
 * @property string $estado
 * @property string|null $escenario_xml
 * @property string|null $comentarios
 * @property int $pk_evento_status
 * @property int|null $pk_evento_categoria
 * @property int|null $pk_evento_tipo
 * @property int|null $pk_boleto_formato_tipo
 * @property int $pk_evento_comision_tipo
 * @property int $promocion
 * @property bool $sin_estructura
 * @property int $bono
 */
class EventoVista extends ReadOnlyViewModel
{
    protected $table = 'view_eventos';

    private ?bool $isRace = null;

    private ?array $locationRow = null;

    protected $primaryKey = 'pk_evento';

    protected $hidden = ['escenario_xml'];

    protected function casts(): array
    {
        return [
            'pk_evento' => 'integer',
            'pk_escenario' => 'integer',
            'pk_evento_status' => 'integer',
            'pk_evento_categoria' => 'integer',
            'pk_evento_tipo' => 'integer',
            'pk_boleto_formato_tipo' => 'integer',
            'pk_evento_comision_tipo' => 'integer',
            'promocion' => 'integer',
            'sin_estructura' => 'boolean',
            'bono' => 'integer',
        ];
    }

    public function sellsWithoutSeatMap(): bool
    {
        return $this->sin_estructura || $this->isRace();
    }

    public function isRace(): bool
    {
        return $this->isRace ??= EventosCategorias::isRace($this->pk_evento_categoria);
    }

    public function ubicacion(): EventLocation
    {
        $this->locationRow ??= EventLocation::rowFor($this);

        return EventLocation::for($this, $this->locationRow);
    }

    public function direccionVisible(): string
    {
        return $this->ubicacion()->place;
    }

    /**
     * Lugar propio del evento (ubicación del mapa o `eventos.direccion`); cuando existe,
     * los boletos lo muestran en vez del recinto.
     */
    public function direccionEvento(): ?string
    {
        return $this->ubicacion()->ownPlace;
    }
}
