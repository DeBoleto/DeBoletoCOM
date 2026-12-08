<?php

namespace App\Modules\Checkout;

use App\Modules\Checkout\Console\CheckRealtimeSeats;
use App\Modules\Checkout\Console\ReconcilePendingPurchases;
use App\Modules\Checkout\Console\SweepSeatHolds;
use App\Modules\Checkout\Events\WebPurchasePaid;
use App\Modules\Checkout\Events\WebTransferRequested;
use App\Modules\Checkout\Listeners\DeliverPurchaseTickets;
use App\Modules\Checkout\Listeners\NotifyLigaMx;
use App\Modules\Checkout\Listeners\SendTransferInstructions;
use App\Modules\Checkout\Listeners\TrackPurchaseConversion;
use Closure;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

use function Illuminate\Support\defer;

class CheckoutServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Event::listen(WebPurchasePaid::class, $this->afterResponse(DeliverPurchaseTickets::class));
        Event::listen(WebPurchasePaid::class, TrackPurchaseConversion::class);
        Event::listen(WebPurchasePaid::class, NotifyLigaMx::class);
        Event::listen(WebTransferRequested::class, $this->afterResponse(SendTransferInstructions::class));

        if ($this->app->runningInConsole()) {
            $this->commands([CheckRealtimeSeats::class, ReconcilePendingPurchases::class, SweepSeatHolds::class]);
        }

        $this->loadRoutesFrom(base_path('routes/modules/checkout.php'));
    }

    private function afterResponse(string $listener): Closure
    {
        return fn (object $event) => defer(fn () => rescue(fn () => $this->app->make($listener)->handle($event)));
    }
}
