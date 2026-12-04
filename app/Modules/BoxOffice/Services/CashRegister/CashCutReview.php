<?php

namespace App\Modules\BoxOffice\Services\CashRegister;

use App\Modules\BoxOffice\Models\CajaApertura;
use App\Modules\BoxOffice\Services\MenuBuilder;
use App\Modules\Shared\Models\LegacyModel;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Revisión de los cortes de caja desde el panel: visto bueno u observación.
 * Pueden revisar los administradores y quien tenga en su menú el privilegio
 * de la sección "cortes-caja".
 */
class CashCutReview
{
    public const SECTION = 'cortes-caja';

    public function __construct(private readonly MenuBuilder $menu) {}

    public function canReview(?Usuarios $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        return collect($this->menu->for($user, 'admin'))
            ->flatMap(fn (array $category) => array_column($category['items'], 'section'))
            ->contains(self::SECTION);
    }

    public function approve(CajaApertura $register, Usuarios $reviewer, ?string $comment): CajaApertura
    {
        return $this->review($register, $reviewer, CajaApertura::REVIEW_APPROVED, $comment);
    }

    public function observe(CajaApertura $register, Usuarios $reviewer, string $observation): CajaApertura
    {
        return $this->review($register, $reviewer, CajaApertura::REVIEW_OBSERVED, $observation);
    }

    private function review(CajaApertura $register, Usuarios $reviewer, int $status, ?string $text): CajaApertura
    {
        return DB::transaction(function () use ($register, $reviewer, $status, $text) {
            $locked = CajaApertura::query()->lockForUpdate()->findOrFail($register->pk_caja_apertura);

            if ($locked->isOpen()) {
                throw ValidationException::withMessages(['observacion' => 'La caja sigue abierta; se revisa cuando el cajero la cierre.']);
            }

            if ($locked->pk_usuario === $reviewer->pk_usuario) {
                throw ValidationException::withMessages(['observacion' => 'No puedes revisar tu propio corte de caja.']);
            }

            $locked->forceFill([
                'revision_estatus' => $status,
                'revision_pk_usuario' => $reviewer->pk_usuario,
                'revision_fecha' => Carbon::now(LegacyModel::legacyTimezone()),
                'revision_observacion' => $text !== null && trim($text) !== '' ? trim($text) : null,
            ])->save();

            activity('cortes_caja')
                ->causedBy($reviewer)
                ->performedOn($locked)
                ->withProperties(['estatus' => $status, 'observacion' => $locked->revision_observacion])
                ->event($status === CajaApertura::REVIEW_APPROVED ? 'CORTE_VISTO_BUENO' : 'CORTE_OBSERVACION')
                ->log(($status === CajaApertura::REVIEW_APPROVED ? 'Dio visto bueno al corte ' : 'Aplicó una observación al corte ').$locked->pk_caja_apertura);

            return $locked;
        });
    }
}
