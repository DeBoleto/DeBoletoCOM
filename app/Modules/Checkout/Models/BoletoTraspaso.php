<?php

namespace App\Modules\Checkout\Models;

use App\Modules\Shared\Models\LegacyModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Traspaso de boletos de una compra a otra persona (tabla boletos_traspasos).
 * Es el historial para aclaraciones: quién envió, a quién, cuándo se aceptó y
 * qué compra se creó. El token del enlace solo se guarda como sha256.
 *
 * @property int $pk_boleto_traspaso
 * @property int $pk_evento
 * @property int $pk_evento_compra_origen
 * @property int $pk_usuario_origen
 * @property string|null $destino_correo
 * @property string|null $destino_telefono
 * @property int|null $pk_usuario_destino
 * @property int|null $pk_evento_compra_destino
 * @property string $estatus
 * @property Carbon $vence_fecha
 */
class BoletoTraspaso extends Model
{
    public const STATUS_PENDING = 'pendiente';

    public const STATUS_ACCEPTED = 'aceptado';

    public const STATUS_CANCELLED = 'cancelado';

    public const STATUS_EXPIRED = 'vencido';

    public $timestamps = false;

    protected $table = 'boletos_traspasos';

    protected $primaryKey = 'pk_boleto_traspaso';

    protected $guarded = ['pk_boleto_traspaso'];

    protected function casts(): array
    {
        return [
            'pk_evento' => 'integer',
            'pk_evento_compra_origen' => 'integer',
            'pk_usuario_origen' => 'integer',
            'pk_usuario_destino' => 'integer',
            'pk_evento_compra_destino' => 'integer',
            'vence_fecha' => 'datetime',
            'aceptado_fecha' => 'datetime',
            'cancelado_fecha' => 'datetime',
            'creacion_fecha' => 'datetime',
        ];
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(BoletoTraspasoDetalle::class, 'pk_boleto_traspaso', 'pk_boleto_traspaso');
    }

    /**
     * Pendiente y sin vencer: se puede aceptar o cancelar.
     */
    public function isOpen(): bool
    {
        return $this->estatus === self::STATUS_PENDING
            && $this->vence_fecha->greaterThan(Carbon::now(LegacyModel::legacyTimezone()));
    }

    /**
     * Correo o teléfono de quien recibe, con la mitad oculta.
     */
    public function maskedDestination(): string
    {
        if ($this->destino_telefono) {
            return '•••• '.substr($this->destino_telefono, -4);
        }

        [$user, $domain] = array_pad(explode('@', (string) $this->destino_correo, 2), 2, '');

        return mb_substr($user, 0, 2).'•••@'.$domain;
    }
}
