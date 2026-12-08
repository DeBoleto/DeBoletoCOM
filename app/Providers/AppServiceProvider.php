<?php

namespace App\Providers;

use App\Mail\HostingerTransport;
use GuzzleHttp\Client;
use Hostinger\Api\AccountApi;
use Hostinger\Api\SendApi;
use Hostinger\Configuration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('hostinger', function (array $config) {
            $api = (new Configuration)->setAccessToken((string) ($config['token'] ?? ''));
            $client = new Client(['base_uri' => $api->getHost(), 'timeout' => (float) ($config['timeout'] ?? 30)]);

            return new HostingerTransport(
                new SendApi($api, $client),
                new AccountApi($api, $client),
                Cache::store(),
                $config['mailbox'] ?? null,
            );
        });

        Horizon::auth(function ($request) {
            return $request->user()?->hasRole('admin') ?? false;
        });
    }
}
