<?php

namespace App\Modules\Checkout\Services;

use App\Modules\BoxOffice\Services\Checkout\TicketIssuer;
use App\Modules\Checkout\Events\TicketsTransferred;
use App\Modules\Checkout\Events\TicketTransferOffered;
use App\Modules\Checkout\Exceptions\TransferException;
use App\Modules\Checkout\Models\BoletoTraspaso;
use App\Modules\Checkout\Models\BoletoTraspasoDetalle;
use App\Modules\Events\Models\EventoLocalidadAsiento;
use App\Modules\Events\Models\Views\EventoFuncionVista;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Shared\Models\LegacyModel;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Models\EventosFuncionesBoletos;
use App\Modules\Users\Models\Usuarios;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Traspaso de boletos digitales: el dueño de una compra los pasa a otra
 * persona por correo o teléfono. Al aceptar, quien recibe obtiene una compra
 * nueva (pagada, en $0, con el tipo de pago original) con boletos de folio
 * nuevo que copian precio, comisiones y fecha de venta; los originales quedan
 * en estatus Transferido y, si se transfirieron todos, la compra también.
 * Carreras y mesas no se transfieren.
 */
class TicketTransfers
{
    public function __construct(private readonly TicketIssuer $issuer) {}

    /**
     * Boletos de la compra que su dueño puede transferir ahora.
     *
     * @return Collection<int, EventosFuncionesBoletos>
     */
    public function transferable(EventosCompras $purchase): Collection
    {
        if (! $this->purchaseAllowsTransfer($purchase)) {
            return collect();
        }

        $tableLocalities = EventoLocalidadAsiento::query()->pluck('pk_evento_localidad')->map(fn ($id) => (int) $id)->all();

        return EventosFuncionesBoletos::query()
            ->where('pk_evento_compra', $purchase->pk_evento_compra)
            ->where('pk_evento_funcion_boleto_status', TicketStatus::Issued->value)
            ->where('ocultar', 0)
            ->where('escaneado', 0)
            ->whereNotIn('pk_evento_localidad', $tableLocalities)
            ->whereNotExists(fn ($query) => $query->from('eventos_contador_boletos as cb')
                ->whereColumn('cb.pk_evento_funcion_boleto', 'eventos_funciones_boletos.pk_evento_funcion_boleto'))
            ->whereNotIn('pk_evento_funcion_boleto', $this->ticketsInOpenTransfers())
            ->orderBy('pk_evento_funcion_boleto')
            ->get();
    }

    /**
     * Lo que ve el dueño en su boleto digital: qué puede enviar, sus traspasos
     * pendientes y a quién pasó cada boleto ya transferido.
     *
     * @return array{transferable: list<int>, pending: list<array<string, mixed>>, transferredTo: array<int, string>, whatsapp: bool}
     */
    public function panel(EventosCompras $purchase): array
    {
        $transfers = BoletoTraspaso::query()
            ->where('pk_evento_compra_origen', $purchase->pk_evento_compra)
            ->whereIn('estatus', [BoletoTraspaso::STATUS_PENDING, BoletoTraspaso::STATUS_ACCEPTED])
            ->with('detalles')
            ->orderBy('pk_boleto_traspaso')
            ->get();

        $pending = $transfers->filter(fn (BoletoTraspaso $transfer) => $transfer->isOpen());
        $transferredTo = [];

        foreach ($transfers->where('estatus', BoletoTraspaso::STATUS_ACCEPTED) as $transfer) {
            foreach ($transfer->detalles as $detail) {
                $transferredTo[$detail->pk_evento_funcion_boleto_origen] = $transfer->maskedDestination();
            }
        }

        return [
            'transferable' => $this->transferable($purchase)->pluck('pk_evento_funcion_boleto')->map(fn ($id) => (int) $id)->values()->all(),
            'pending' => $pending->map(fn (BoletoTraspaso $transfer) => [
                'id' => $transfer->pk_boleto_traspaso,
                'destination' => $transfer->maskedDestination(),
                'tickets' => $transfer->detalles->pluck('pk_evento_funcion_boleto_origen')->map(fn ($id) => (int) $id)->values()->all(),
                'expiresAt' => $transfer->vence_fecha->toIso8601String(),
            ])->values()->all(),
            'transferredTo' => $transferredTo,
            'whatsapp' => self::whatsappEnabled(),
        ];
    }

    /**
     * Nombre de quien envió los boletos de una compra recibida por traspaso.
     *
     * @param  list<int>  $purchaseIds
     * @return array<int, string>
     */
    public function senders(array $purchaseIds): array
    {
        if ($purchaseIds === []) {
            return [];
        }

        return BoletoTraspaso::query()
            ->join('usuarios as u', 'u.pk_usuario', '=', 'boletos_traspasos.pk_usuario_origen')
            ->whereIn('pk_evento_compra_destino', $purchaseIds)
            ->pluck('u.nombre', 'pk_evento_compra_destino')
            ->map(fn ($name) => trim((string) $name) ?: 'otra persona')
            ->all();
    }

    /**
     * @param  list<int>  $ticketIds
     * @return array{transfer: BoletoTraspaso, token: string}
     *
     * @throws TransferException
     */
    public function start(EventosCompras $purchase, Usuarios $owner, array $ticketIds, ?string $email, ?string $phone): array
    {
        $email = $email !== null && trim($email) !== '' ? Str::lower(trim($email)) : null;
        $phone = $phone !== null && trim($phone) !== '' ? preg_replace('/\D/', '', $phone) : null;

        if ((int) $purchase->pk_usuario !== (int) $owner->pk_usuario) {
            throw new TransferException('Solo el dueño de la compra puede transferir sus boletos.');
        }

        if (($email === null) === ($phone === null)) {
            throw new TransferException('Escribe el correo o el teléfono de quien recibirá los boletos.');
        }

        if ($phone !== null && ! self::whatsappEnabled()) {
            throw new TransferException('Por ahora los boletos solo se transfieren por correo.');
        }

        if (($phone !== null && $phone === preg_replace('/\D/', '', (string) $owner->telefono))
            || ($email !== null && $email === Str::lower((string) $owner->correo))) {
            throw new TransferException('No puedes transferirte boletos a ti mismo.');
        }

        $ticketIds = array_values(array_unique(array_map('intval', $ticketIds)));
        $allowed = $this->transferable($purchase)->pluck('pk_evento_funcion_boleto')->map(fn ($id) => (int) $id)->all();

        if ($ticketIds === [] || array_diff($ticketIds, $allowed) !== []) {
            throw new TransferException('Alguno de los boletos ya no se puede transferir. Actualiza la página.');
        }

        $token = bin2hex(random_bytes(32));
        $now = Carbon::now(LegacyModel::legacyTimezone());

        $transfer = DB::transaction(function () use ($purchase, $owner, $ticketIds, $email, $phone, $token, $now) {
            $transfer = BoletoTraspaso::query()->create([
                'pk_evento' => $purchase->pk_evento,
                'pk_evento_compra_origen' => $purchase->pk_evento_compra,
                'pk_usuario_origen' => $owner->pk_usuario,
                'destino_correo' => $email,
                'destino_telefono' => $phone,
                'token_hash' => hash('sha256', $token),
                'estatus' => BoletoTraspaso::STATUS_PENDING,
                'vence_fecha' => $this->expiresAt($purchase, $now),
                'creacion_fecha' => $now,
            ]);

            foreach ($ticketIds as $ticketId) {
                BoletoTraspasoDetalle::query()->create([
                    'pk_boleto_traspaso' => $transfer->pk_boleto_traspaso,
                    'pk_evento_funcion_boleto_origen' => $ticketId,
                ]);
            }

            activity('boletos')
                ->causedBy($owner)
                ->withProperties(['traspaso' => $transfer->pk_boleto_traspaso, 'compra' => $purchase->pk_evento_compra, 'boletos' => $ticketIds, 'destino' => $email ?? $phone])
                ->event('TRASPASO_ENVIADO')
                ->log("Envió {$this->plural(count($ticketIds))} de la compra {$purchase->pk_evento_compra}");

            return $transfer;
        });

        TicketTransferOffered::dispatch($transfer->pk_boleto_traspaso, $token);

        return ['transfer' => $transfer, 'token' => $token];
    }

    /**
     * Manda de nuevo el enlace de un traspaso pendiente. Solo se guarda el
     * hash del token, así que se genera un enlace nuevo y el anterior deja de
     * funcionar; el vencimiento no cambia.
     *
     * @throws TransferException
     */
    public function resend(BoletoTraspaso $transfer, Usuarios $owner): string
    {
        $token = bin2hex(random_bytes(32));

        DB::transaction(function () use ($transfer, $owner, $token) {
            $locked = BoletoTraspaso::query()->lockForUpdate()->findOrFail($transfer->pk_boleto_traspaso);

            if ($locked->pk_usuario_origen !== (int) $owner->pk_usuario) {
                throw new TransferException('Solo quien envió los boletos puede reenviar el enlace.');
            }

            if (! $locked->isOpen()) {
                throw new TransferException('Este traspaso ya no está pendiente.');
            }

            $locked->forceFill(['token_hash' => hash('sha256', $token)])->save();

            activity('boletos')
                ->causedBy($owner)
                ->withProperties(['traspaso' => $locked->pk_boleto_traspaso])
                ->event('TRASPASO_REENVIADO')
                ->log("Reenvió el enlace del traspaso {$locked->pk_boleto_traspaso}");
        });

        TicketTransferOffered::dispatch($transfer->pk_boleto_traspaso, $token);

        return $token;
    }

    public static function whatsappEnabled(): bool
    {
        return (bool) config('checkout.transfer.whatsapp', false);
    }

    /**
     * @throws TransferException
     */
    public function cancel(BoletoTraspaso $transfer, Usuarios $owner): void
    {
        DB::transaction(function () use ($transfer, $owner) {
            $locked = BoletoTraspaso::query()->lockForUpdate()->findOrFail($transfer->pk_boleto_traspaso);

            if ($locked->pk_usuario_origen !== (int) $owner->pk_usuario) {
                throw new TransferException('Solo quien envió los boletos puede cancelar el traspaso.');
            }

            if ($locked->estatus !== BoletoTraspaso::STATUS_PENDING) {
                throw new TransferException('Este traspaso ya no se puede cancelar.');
            }

            $locked->forceFill(['estatus' => BoletoTraspaso::STATUS_CANCELLED, 'cancelado_fecha' => Carbon::now(LegacyModel::legacyTimezone())])->save();
        });
    }

    /**
     * El traspaso de un enlace, en cualquier estado; si ya venció se marca como vencido.
     */
    public function find(string $token): ?BoletoTraspaso
    {
        $transfer = BoletoTraspaso::query()->where('token_hash', hash('sha256', $token))->first();

        if ($transfer !== null && $transfer->estatus === BoletoTraspaso::STATUS_PENDING && ! $transfer->isOpen()) {
            $transfer->forceFill(['estatus' => BoletoTraspaso::STATUS_EXPIRED])->save();
        }

        return $transfer;
    }

    /**
     * Quien recibe acepta: compra nueva con boletos de folio nuevo.
     *
     * @throws TransferException
     */
    public function accept(BoletoTraspaso $transfer, ?string $ip, ?string $userAgent): EventosCompras
    {
        $purchase = DB::transaction(function () use ($transfer, $ip, $userAgent) {
            $locked = BoletoTraspaso::query()->lockForUpdate()->findOrFail($transfer->pk_boleto_traspaso);

            if (! $locked->isOpen()) {
                throw new TransferException(match ($locked->estatus) {
                    BoletoTraspaso::STATUS_ACCEPTED => 'Estos boletos ya se aceptaron.',
                    BoletoTraspaso::STATUS_CANCELLED => 'Quien te envió los boletos canceló el traspaso.',
                    default => 'El enlace venció. Pide que te envíen los boletos de nuevo.',
                });
            }

            $origin = EventosCompras::query()->lockForUpdate()->findOrFail($locked->pk_evento_compra_origen);
            $details = $locked->detalles()->get();
            $tickets = EventosFuncionesBoletos::query()
                ->whereKey($details->pluck('pk_evento_funcion_boleto_origen'))
                ->lockForUpdate()
                ->get()
                ->keyBy('pk_evento_funcion_boleto');

            foreach ($details as $detail) {
                $ticket = $tickets->get($detail->pk_evento_funcion_boleto_origen);

                if ($ticket === null || ! $this->stillTransferable($ticket, $origin)) {
                    throw new TransferException('Alguno de los boletos ya no está disponible para transferir. Pide que te los envíen de nuevo.');
                }
            }

            $recipient = $this->recipient($locked);
            $now = Carbon::now(LegacyModel::legacyTimezone());
            $purchase = $this->issuer->newPurchase(
                $recipient,
                $origin->pk_evento,
                $origin->pk_evento_funcion,
                PaymentType::tryFrom((int) $origin->pk_evento_compra_tipo),
                ['estatus' => PurchaseStatus::Paid->value, 'pk_evento_compra_tipo' => $origin->pk_evento_compra_tipo],
            );

            foreach ($details as $detail) {
                $original = $tickets->get($detail->pk_evento_funcion_boleto_origen);
                $copy = $this->copyTicket($original, $purchase, $recipient, (int) $origin->pk_usuario);
                $original->forceFill(['pk_evento_funcion_boleto_status' => TicketStatus::Transferred->value])->save();
                $detail->forceFill(['pk_evento_funcion_boleto_destino' => $copy->pk_evento_funcion_boleto])->save();
            }

            $remaining = EventosFuncionesBoletos::query()
                ->where('pk_evento_compra', $origin->pk_evento_compra)
                ->where('ocultar', 0)
                ->where('pk_evento_funcion_boleto_status', '!=', TicketStatus::Transferred->value)
                ->exists();

            if (! $remaining) {
                $origin->forceFill(['estatus' => PurchaseStatus::Transferred->value])->save();
            }

            $locked->forceFill([
                'estatus' => BoletoTraspaso::STATUS_ACCEPTED,
                'pk_usuario_destino' => $recipient->pk_usuario,
                'pk_evento_compra_destino' => $purchase->pk_evento_compra,
                'aceptado_fecha' => $now,
                'aceptado_ip' => $ip !== null ? Str::limit($ip, 45, '') : null,
                'aceptado_user_agent' => $userAgent !== null ? Str::limit($userAgent, 255, '') : null,
            ])->save();

            activity('boletos')
                ->causedBy($recipient)
                ->withProperties([
                    'traspaso' => $locked->pk_boleto_traspaso,
                    'compra_origen' => $origin->pk_evento_compra,
                    'compra_destino' => $purchase->pk_evento_compra,
                    'boletos' => $details->pluck('pk_evento_funcion_boleto_destino', 'pk_evento_funcion_boleto_origen')->all(),
                ])
                ->event('BOLETOS_TRANSFERIDOS')
                ->log("Aceptó {$this->plural($details->count())} de la compra {$origin->pk_evento_compra}");

            return $purchase;
        });

        TicketsTransferred::dispatch($transfer->pk_boleto_traspaso);

        return $purchase;
    }

    private function purchaseAllowsTransfer(EventosCompras $purchase): bool
    {
        if ($purchase->status() !== PurchaseStatus::Paid) {
            return false;
        }

        $event = EventoVista::query()->find($purchase->pk_evento);
        $function = EventoFuncionVista::query()->find($purchase->pk_evento_funcion);

        return $event !== null && ! $event->isRace()
            && $function !== null && $this->startsAt($function)->greaterThan(Carbon::now(LegacyModel::legacyTimezone()));
    }

    private function stillTransferable(EventosFuncionesBoletos $ticket, EventosCompras $origin): bool
    {
        return (int) $ticket->pk_evento_compra === (int) $origin->pk_evento_compra
            && (int) $ticket->pk_evento_funcion_boleto_status === TicketStatus::Issued->value
            && ! $ticket->ocultar
            && ! (int) $ticket->getAttribute('escaneado')
            && ! DB::table('eventos_contador_boletos')->where('pk_evento_funcion_boleto', $ticket->pk_evento_funcion_boleto)->exists();
    }

    /**
     * @return list<int>
     */
    private function ticketsInOpenTransfers(): array
    {
        return BoletoTraspasoDetalle::query()
            ->join('boletos_traspasos as t', 't.pk_boleto_traspaso', '=', 'boletos_traspasos_detalle.pk_boleto_traspaso')
            ->where('t.estatus', BoletoTraspaso::STATUS_PENDING)
            ->where('t.vence_fecha', '>', Carbon::now(LegacyModel::legacyTimezone()))
            ->pluck('pk_evento_funcion_boleto_origen')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function expiresAt(EventosCompras $purchase, Carbon $now): Carbon
    {
        $byHours = $now->copy()->addHours((int) config('checkout.transfer.hours', 72));
        $function = EventoFuncionVista::query()->find($purchase->pk_evento_funcion);

        return $function === null ? $byHours : $byHours->min($this->startsAt($function));
    }

    private function startsAt(EventoFuncionVista $function): Carbon
    {
        return Carbon::parse((string) $function->getRawOriginal('fecha'), LegacyModel::legacyTimezone());
    }

    private function recipient(BoletoTraspaso $transfer): Usuarios
    {
        $existing = $transfer->destino_telefono
            ? Usuarios::query()->activos()->conTelefono($transfer->destino_telefono)->first()
            : Usuarios::query()->activos()->whereRaw('LOWER(correo) = ?', [$transfer->destino_correo])->first();

        if ($existing !== null) {
            return $existing;
        }

        $customer = new Usuarios;
        $customer->forceFill([
            'pk_usuario_tipo' => (int) config('checkout.customer_type'),
            'tipe_login' => 2,
            'nombre' => '',
            'apellido_paterno' => '',
            'apellido_materno' => '',
            'correo' => $transfer->destino_correo,
            'telefono' => $transfer->destino_telefono,
            'password' => Str::password(32),
            'eliminado' => 0,
        ])->save();

        return $customer;
    }

    private function copyTicket(EventosFuncionesBoletos $original, EventosCompras $purchase, Usuarios $recipient, int $originOwner): EventosFuncionesBoletos
    {
        $copy = new EventosFuncionesBoletos;
        $copy->forceFill([
            'pk_evento' => $original->pk_evento,
            'pk_evento_funcion' => $original->pk_evento_funcion,
            'pk_evento_localidad' => $original->pk_evento_localidad,
            'pk_evento_localidad_especiales' => $original->pk_evento_localidad_especiales,
            'pk_evento_periodo_venta' => $original->pk_evento_periodo_venta,
            'pk_evento_funcion_boleto_status' => TicketStatus::Issued->value,
            'pk_evento_compra' => $purchase->pk_evento_compra,
            'asiento' => $original->asiento,
            'precio' => $original->precio,
            'comision_deboleto' => $original->comision_deboleto,
            'comision_servicio' => $original->comision_servicio,
            'cortesia' => $original->cortesia,
            'impresion' => false,
            'ocultar' => false,
            'codigo' => bin2hex(random_bytes(16)),
            'adquisicion_pk_usuario' => (int) $original->adquisicion_pk_usuario === $originOwner
                ? $recipient->pk_usuario
                : $original->adquisicion_pk_usuario,
            'adquisicion_fecha' => $original->getRawOriginal('adquisicion_fecha'),
        ])->save();

        return $copy;
    }

    private function plural(int $count): string
    {
        return $count === 1 ? '1 boleto' : "{$count} boletos";
    }
}
