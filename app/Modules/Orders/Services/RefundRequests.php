<?php

namespace App\Modules\Orders\Services;

use App\Modules\BoxOffice\Support\SeatLabel;
use App\Modules\BoxOffice\Support\SpanishDate;
use App\Modules\Events\Models\Eventos;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Enums\RefundStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Orders\Models\ReembolsoCompra;
use App\Modules\Shared\Models\LegacyModel;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Solicitudes de reembolso de compras de eventos cancelados, con las reglas de
 * deboletox: evento cancelado y con el registro abierto, compra pagada que no
 * sea cortesía y una sola solicitud por compra.
 */
class RefundRequests
{
    /**
     * Compra que se puede reembolsar, verificada con el correo de quien la hizo.
     *
     * @return array<string, mixed>
     */
    public function eligible(int $purchaseId, string $email): array
    {
        $purchase = $this->purchase($purchaseId);
        $this->assertOwner($purchase, $email);

        $request = ReembolsoCompra::query()->where('pk_evento_compra', $purchaseId)->first();
        if ($request) {
            $this->fail($purchase->estatus === PurchaseStatus::Cancelled->value || (int) $request->estatus === RefundStatus::Refunded->value
                ? 'Esta compra ya fue reembolsada.'
                : 'Esta compra ya tiene una solicitud de reembolso. Puedes consultar su estado en la pestaña Consultar solicitud.');
        }

        $event = Eventos::query()->find($purchase->pk_evento);
        if (! $event || (int) $event->pk_evento_status !== Eventos::STATUS_CANCELLED) {
            $this->fail('Solo se reembolsan compras de eventos cancelados. Si el evento se pospuso, tus boletos siguen siendo válidos para la nueva fecha.');
        }

        if ((int) $event->getAttribute('reembolsado') === 1) {
            $this->fail('El plazo para solicitar reembolsos de este evento ya terminó.');
        }

        if ($purchase->pk_evento_compra_tipo === PaymentType::Courtesy->value) {
            $this->fail('Los boletos de cortesía no se reembolsan.');
        }

        if ($purchase->estatus !== PurchaseStatus::Paid->value) {
            $this->fail('Esta compra no aparece como pagada, por lo que no se puede reembolsar.');
        }

        return $this->summary($purchase);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submit(int $purchaseId, string $email, array $data, UploadedFile $identification, ?UploadedFile $ticketsProof): ReembolsoCompra
    {
        $summary = $this->eligible($purchaseId, $email);

        if ($summary['boxOffice'] && ! $ticketsProof) {
            throw ValidationException::withMessages(['boletos' => 'Sube una foto o PDF de tus boletos impresos.']);
        }

        $stored = [];

        try {
            $stored['ine'] = $this->store($identification, $purchaseId, 'identificacion');
            $stored['boletos'] = $ticketsProof ? $this->store($ticketsProof, $purchaseId, 'boletos') : null;

            return DB::transaction(function () use ($purchaseId, $data, $stored) {
                if (ReembolsoCompra::query()->where('pk_evento_compra', $purchaseId)->lockForUpdate()->exists()) {
                    $this->fail('Esta compra ya tiene una solicitud de reembolso.');
                }

                $bank = (int) $data['banco'];

                $request = new ReembolsoCompra;
                $request->forceFill([
                    'pk_evento_compra' => $purchaseId,
                    'ine' => $stored['ine'],
                    'boletos' => $stored['boletos'],
                    'titular_tarjeta' => $data['titular'],
                    'banco' => $bank,
                    'otros' => $bank === (int) config('refunds.other_bank') ? $data['otro_banco'] : null,
                    'tarjeta' => $data['tarjeta'],
                    'no_cuenta' => $data['cuenta'] ?? null,
                    'email' => $data['correo'],
                    'telefono' => $data['telefono'],
                    'estatus' => RefundStatus::Received->value,
                    'creacion_fecha' => Carbon::now(LegacyModel::legacyTimezone()),
                ])->save();

                return $request;
            });
        } catch (\Throwable $exception) {
            Storage::disk(config('refunds.disk'))->delete(array_filter($stored));

            throw $exception;
        }
    }

    /**
     * Estado de la solicitud de una compra, verificado con el correo de la
     * solicitud o el de la cuenta que hizo la compra.
     *
     * @return array<string, mixed>
     */
    public function status(int $purchaseId, string $email): array
    {
        $request = ReembolsoCompra::query()->where('pk_evento_compra', $purchaseId)->first();
        $purchase = EventosCompras::query()->find($purchaseId);

        $matches = $request && $purchase && (
            $this->sameEmail((string) $request->email, $email)
            || $this->sameEmail((string) $purchase->usuario?->correo, $email)
        );

        if (! $matches) {
            $this->fail('No encontramos una solicitud de reembolso con ese folio y correo.', 'folio');
        }

        $refunded = (int) $request->estatus === RefundStatus::Refunded->value || $purchase->estatus === PurchaseStatus::Cancelled->value;

        return $this->summary($purchase) + [
            'request' => [
                'id' => (int) $request->pk_reembolso_compra,
                'refunded' => $refunded,
                'status' => ($refunded ? RefundStatus::Refunded : RefundStatus::Received)->label(),
                'requestedAt' => $request->creacion_fecha ? SpanishDate::long($request->creacion_fecha) : null,
                'hasReceipt' => $refunded && filled($request->evidencia) && $this->isLocal((string) $request->evidencia),
            ],
        ];
    }

    public function receipt(int $purchaseId): ?string
    {
        $path = ReembolsoCompra::query()->where('pk_evento_compra', $purchaseId)->value('evidencia');

        return $path && $this->isLocal($path) && Storage::disk(config('refunds.disk'))->exists($path) ? $path : null;
    }

    public function resolve(ReembolsoCompra $request, ?UploadedFile $receipt): void
    {
        $path = $receipt ? $this->store($receipt, (int) $request->pk_evento_compra, 'comprobante') : null;

        DB::transaction(function () use ($request, $path) {
            $request->forceFill(array_filter([
                'estatus' => RefundStatus::Refunded->value,
                'evidencia' => $path,
            ], fn ($value) => $value !== null))->save();

            EventosCompras::query()->whereKey($request->pk_evento_compra)->update(['estatus' => PurchaseStatus::Cancelled->value]);
        });
    }

    public function isLocal(string $path): bool
    {
        return str_starts_with($path, config('refunds.directory').'/');
    }

    private function purchase(int $purchaseId): EventosCompras
    {
        $purchase = EventosCompras::query()->with('usuario')->find($purchaseId);

        if (! $purchase) {
            $this->fail('No encontramos una compra con ese folio. Revisa el número en tu correo de confirmación o en tu boleto.', 'folio');
        }

        return $purchase;
    }

    private function assertOwner(EventosCompras $purchase, string $email): void
    {
        if ($purchase->pk_evento_compra_tipo === PaymentType::Web->value && ! $this->sameEmail((string) $purchase->usuario?->correo, $email)) {
            $this->fail('El correo no coincide con el de la cuenta que hizo la compra.', 'correo');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(EventosCompras $purchase): array
    {
        $event = EventoVista::query()->find($purchase->pk_evento);
        $tickets = EventosFuncionesBoletos::query()
            ->with('localidad:pk_evento_localidad,evento_localidad')
            ->where('pk_evento_compra', $purchase->pk_evento_compra)
            ->orderBy('pk_evento_funcion_boleto')
            ->get();
        $function = $purchase->funcion;

        return [
            'id' => (int) $purchase->pk_evento_compra,
            'event' => $event?->evento ?? '',
            'venue' => trim(implode(', ', array_filter([$event?->escenario, $event?->ciudad]))),
            'date' => $function?->fecha ? SpanishDate::long($function->fecha) : null,
            'boxOffice' => (int) $purchase->pk_evento_compra_tipo !== PaymentType::Web->value,
            'payment' => PaymentType::tryFrom((int) $purchase->pk_evento_compra_tipo)?->label() ?? 'Venta web',
            'tickets' => $tickets->map(fn (EventosFuncionesBoletos $ticket) => [
                'zone' => $ticket->localidad?->evento_localidad ?? '',
                'seat' => collect(SeatLabel::parts((string) $ticket->asiento))->map(fn ($part) => "{$part['label']} {$part['value']}")->implode(' · ') ?: 'Admisión general',
                'price' => $ticket->cortesia ? 0.0 : (float) $ticket->precio,
            ])->values()->all(),
            'refundable' => (float) $tickets->reject(fn ($ticket) => $ticket->cortesia)->sum('precio'),
        ];
    }

    private function store(UploadedFile $file, int $purchaseId, string $kind): string
    {
        $name = $purchaseId.'-'.$kind.'-'.Str::random(24).'.'.strtolower($file->extension() ?: $file->getClientOriginalExtension());

        return $file->storeAs(config('refunds.directory'), $name, config('refunds.disk'));
    }

    private function sameEmail(string $a, string $b): bool
    {
        return $a !== '' && mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    private function fail(string $message, string $field = 'folio'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
