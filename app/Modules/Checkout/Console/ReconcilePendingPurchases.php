<?php

namespace App\Modules\Checkout\Console;

use App\Modules\Checkout\Services\PaymentProcessor;
use App\Modules\Checkout\Services\PendingPurchaseWriter;
use App\Modules\Checkout\Services\PurchaseFinalizer;
use App\Modules\Checkout\Services\SeatHolds;
use App\Modules\Orders\Enums\PaymentType;
use App\Modules\Orders\Enums\PurchaseStatus;
use App\Modules\Orders\Models\EventosCompras;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Shared\Models\LegacyModel;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Revisa las compras web que siguen esperando pago.
 *
 * - Tarjeta (estatus 5): desde `checkout.card_review_since` y con más de
 *   `checkout.card_review_hours` horas se consultan en OpenPay; las cobradas
 *   pasan a pagadas y las demás se quedan como están.
 * - Transferencia SPEI (estatus 4): al vencer su plazo se cierran si se pagaron
 *   o se liberan sus asientos.
 *
 * También borra las retenciones de asientos caducadas.
 */
class ReconcilePendingPurchases extends Command
{
    protected $signature = 'checkout:reconcile';

    protected $description = 'Cierra las compras web cobradas en OpenPay, libera transferencias vencidas y limpia retenciones vencidas';

    public function handle(PaymentProcessor $payments, PurchaseFinalizer $finalizer, SeatHolds $holds): int
    {
        $now = Carbon::now(LegacyModel::legacyTimezone());
        $this->line("[{$now->toDateTimeString()}] Conciliación de compras web");

        $this->reviewCardPayments($payments, $finalizer, $now);
        $this->releaseExpiredTransfers($payments, $finalizer, $now);
        $this->closeStripeSessions($payments, $now);

        $purged = $holds->purgeExpired();
        $this->info("Retenciones vencidas eliminadas: {$purged}");

        return self::SUCCESS;
    }

    private function reviewCardPayments(PaymentProcessor $payments, PurchaseFinalizer $finalizer, Carbon $now): void
    {
        $since = Carbon::parse((string) config('checkout.card_review_since'), LegacyModel::legacyTimezone());
        $dueBefore = $now->copy()->subHours((int) config('checkout.card_review_hours'));
        $counts = ['paid' => 0, 'unchanged' => 0, 'errors' => 0];
        $toReview = $this->cardPayments($since)->where('creacion_fecha', '<', $dueBefore)->count();
        $this->info("Compras con tarjeta por revisar: {$toReview}");

        $this->cardPayments($since)
            ->where('creacion_fecha', '<', $dueBefore)
            ->lazyById(100, 'pk_evento_compra')
            ->each(function (EventosCompras $purchase) use ($payments, $finalizer, &$counts) {
                if (($finalizer->snapshot($purchase)['source'] ?? null) !== PendingPurchaseWriter::SOURCE || ! ($purchase->pk_openpay || $purchase->pk_stripe)) {
                    $counts['unchanged']++;

                    return;
                }

                try {
                    $payments->confirmIfPaid($purchase) ? $counts['paid']++ : $counts['unchanged']++;
                } catch (PaymentException $exception) {
                    $counts['errors']++;
                    $this->warn("Compra {$purchase->pk_evento_compra}: {$exception->getMessage()}");
                }
            });

        $waiting = $this->cardPayments($since)->where('creacion_fecha', '>=', $dueBefore)->count();

        $this->info("Compras con tarjeta marcadas como pagadas: {$counts['paid']}");
        $this->info("Compras con tarjeta que se quedaron igual: {$counts['unchanged']}");
        $this->info("Compras con tarjeta que no se pudieron consultar: {$counts['errors']}");
        $this->info("Compras con tarjeta que aún no cumplen {$this->hours()} horas: {$waiting}");

        Log::info('Revisión de compras con tarjeta en espera de pago', ['to_review' => $toReview] + $counts + ['waiting' => $waiting]);
    }

    private function releaseExpiredTransfers(PaymentProcessor $payments, PurchaseFinalizer $finalizer, Carbon $now): void
    {
        EventosCompras::query()
            ->where('pk_evento_compra_tipo', PaymentType::Web->value)
            ->where('estatus', PurchaseStatus::AwaitingTransfer->value)
            ->where('creacion_fecha', '<', $now->copy()->subHours((int) config('checkout.transfer_hours'))->subMinutes(15))
            ->orderBy('pk_evento_compra')
            ->limit(200)
            ->get()
            ->each(function (EventosCompras $purchase) use ($payments, $finalizer) {
                if (($finalizer->snapshot($purchase)['source'] ?? null) !== PendingPurchaseWriter::SOURCE) {
                    return;
                }

                if (! $purchase->pk_openpay) {
                    $finalizer->release($purchase);

                    return;
                }

                try {
                    $charge = $payments->sync($purchase);
                } catch (PaymentException $exception) {
                    $this->warn("Compra {$purchase->pk_evento_compra}: {$exception->getMessage()}");

                    return;
                }

                if (! $charge->isPaid()) {
                    $finalizer->release($purchase, PurchaseStatus::Rejected);
                }
            });
    }

    /**
     * Las sesiones de Stripe vencen solas: al pasar su tiempo se consultan y,
     * si no se pagaron, se liberan los boletos.
     */
    private function closeStripeSessions(PaymentProcessor $payments, Carbon $now): void
    {
        $closed = 0;

        EventosCompras::query()
            ->where('pk_evento_compra_tipo', PaymentType::Web->value)
            ->where('estatus', PurchaseStatus::AwaitingPayment->value)
            ->whereNotNull('pk_stripe')
            ->where('creacion_fecha', '<', $now->copy()->subMinutes(max(30, (int) config('checkout.stripe_session_minutes')) + 5))
            ->orderBy('pk_evento_compra')
            ->limit(200)
            ->get()
            ->each(function (EventosCompras $purchase) use ($payments, &$closed) {
                try {
                    $charge = $payments->sync($purchase);
                } catch (PaymentException $exception) {
                    $this->warn("Compra {$purchase->pk_evento_compra}: {$exception->getMessage()}");

                    return;
                }

                $closed += $charge->isPaid() || $charge->status->isFinalFailure() ? 1 : 0;
            });

        $this->info("Compras con Stripe cerradas: {$closed}");
    }

    /**
     * @return Builder<EventosCompras>
     */
    private function cardPayments(Carbon $since): Builder
    {
        return EventosCompras::query()
            ->where('pk_evento_compra_tipo', PaymentType::Web->value)
            ->where('estatus', PurchaseStatus::AwaitingPayment->value)
            ->where('creacion_fecha', '>=', $since);
    }

    private function hours(): int
    {
        return (int) config('checkout.card_review_hours');
    }
}
