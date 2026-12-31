<?php

namespace App\Modules\Checkout\Console;

use App\Modules\Checkout\Services\PaymentProcessor;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Exceptions\PaymentException;
use Illuminate\Console\Command;

/**
 * Consulta en OpenPay el cargo de una compra y lo compara con su estatus en
 * DeBoleto. Por defecto solo lee; con --confirmar marca la compra como pagada
 * si OpenPay ya la cobró (lo mismo que hace checkout:reconcile).
 *
 *   php artisan openpay:status 12345        (pk_evento_compra)
 *   php artisan openpay:status WEBABC123    (código de la compra)
 *   php artisan openpay:status trxxxxxxxx   (id del cargo en OpenPay)
 */
class OpenPayPurchaseStatus extends Command
{
    protected $signature = 'openpay:status
        {compra : pk_evento_compra, código de la compra o id del cargo de OpenPay}
        {--confirmar : Si OpenPay ya la cobró, marcar la compra como pagada}';

    protected $description = 'Muestra el estatus en OpenPay del cargo de una compra (solo lectura salvo --confirmar)';

    public function handle(PaymentGateway $gateway, PaymentProcessor $payments): int
    {
        $purchase = $this->find((string) $this->argument('compra'));

        if ($purchase === null) {
            $this->error('No encontré la compra "'.$this->argument('compra').'" (busqué por pk_evento_compra, código e id de OpenPay).');

            return self::FAILURE;
        }

        $local = $purchase->status();
        $this->line("<options=bold>Compra {$purchase->pk_evento_compra}</>");
        $this->line("  Código: {$purchase->codigo}");
        $this->line('  Estatus en DeBoleto: '.($local?->name ?? 'desconocido')." ({$purchase->estatus})");
        $this->line('  Total: $'.number_format((float) $purchase->total_compra, 2).' · creada '.$purchase->creacion_fecha);

        if (! $purchase->pk_openpay) {
            $this->error($purchase->pk_stripe
                ? "La compra se pagó con Stripe ({$purchase->pk_stripe}), no tiene cargo de OpenPay."
                : 'La compra no tiene cargo de OpenPay (pk_openpay vacío).');

            return self::FAILURE;
        }

        try {
            $charge = $gateway->charge((string) $purchase->pk_openpay);
        } catch (PaymentException $exception) {
            $this->error("OpenPay no devolvió el cargo {$purchase->pk_openpay}: {$exception->getMessage()} (código {$exception->getCode()})");

            return self::FAILURE;
        }

        $this->newLine();
        $this->line("<options=bold>Cargo {$charge->id}</> (".(config('services.openpay.production') ? 'producción' : 'sandbox').')');
        $this->line("  Estatus en OpenPay: {$charge->status->value}");
        $this->line('  Monto: $'.number_format($charge->amount, 2)." · método {$charge->method} · order_id ".($charge->orderId ?? '—'));

        if ($charge->card !== null) {
            $this->line('  Tarjeta: '.trim(($charge->card->brand ?? '').' '.$charge->card->maskedNumber.' '.($charge->card->bank ?? '')));
        }

        if ($charge->errorMessage) {
            $this->line("  Error de OpenPay: {$charge->errorMessage}");
        }

        $this->newLine();
        $this->verdict($purchase, $local, $charge->isPaid(), $payments);

        return self::SUCCESS;
    }

    private function verdict(EventosCompras $purchase, ?PurchaseStatus $local, bool $charged, PaymentProcessor $payments): void
    {
        if ($charged && $local === PurchaseStatus::Paid) {
            $this->info('OK: OpenPay la cobró y en DeBoleto está pagada.');

            return;
        }

        if (! $charged) {
            $this->option('confirmar')
                ? $this->warn('No se cambió la compra: OpenPay no la ha cobrado.')
                : $this->warn('OpenPay no la ha cobrado.');

            return;
        }

        if (! $this->option('confirmar')) {
            $this->warn('OpenPay ya la cobró pero en DeBoleto no está pagada. Corre de nuevo con --confirmar para marcarla como pagada y enviar los boletos.');

            return;
        }

        try {
            $paid = $payments->confirmIfPaid($purchase);
        } catch (PaymentException $exception) {
            $this->error("No se pudo confirmar: {$exception->getMessage()}");

            return;
        }

        $paid
            ? $this->info('La compra quedó pagada y se enviarán los boletos.')
            : $this->warn('No se cambió la compra: el cargo no coincide con la compra o ya estaba liberada. Revisa storage/logs.');
    }

    private function find(string $value): ?EventosCompras
    {
        if (ctype_digit($value)) {
            $byId = EventosCompras::query()->find((int) $value);

            if ($byId !== null) {
                return $byId;
            }
        }

        return EventosCompras::query()->where('codigo', $value)->first()
            ?? EventosCompras::query()->where('pk_openpay', $value)->first();
    }
}
