<?php

use App\Http\Middleware\FreshDocumentResponse;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['_fbp', '_fbc']);

        $middleware->append(FreshDocumentResponse::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::using(6),
        ]);

        $middleware->redirectGuestsTo(fn (Request $request) => match (true) {
            $request->is('boxoffice', 'boxoffice/*') => route('boxoffice.login'),
            $request->is('dashboard', 'dashboard/*') => route('admin.login'),
            default => route('login'),
        });

        $middleware->redirectUsersTo(fn (Request $request) => match (true) {
            $request->is('boxoffice', 'boxoffice/*') => route('boxoffice.dashboard'),
            $request->is('dashboard', 'dashboard/*') => route('admin.home'),
            default => config('fortify.home', '/admin'),
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*')
                || $request->is('webhooks/*')
                || ($request->is('boxoffice/*', 'dashboard/*', 'compra/*') && $request->expectsJson() && ! $request->header('X-Inertia')),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if (! config('app.debug')
                && $request->isMethod('GET')
                && $request->header('X-Inertia')
                && in_array($response->getStatusCode(), [403, 404, 500], true)) {
                return Inertia::location($request->fullUrl());
            }

            return $response;
        });
    })->create();
