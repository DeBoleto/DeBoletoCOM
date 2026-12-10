<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('checkout:reconcile')->everyFiveMinutes()->withoutOverlapping()->appendOutputTo(storage_path('logs/checkout-reconcile.log'));
Schedule::command('checkout:sweep-holds')->everyFifteenSeconds()->withoutOverlapping();
Schedule::command('virtual-queue:release')->everyTenSeconds()->withoutOverlapping();
