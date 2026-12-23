<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class FreshDocumentResponse
{
    private const TYPES = ['application/pdf', 'application/zip'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! self::isDocument($response)) {
            return $response;
        }

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        $disposition = $response->headers->get('Content-Disposition');

        if ($disposition) {
            $stamp = Carbon::now(config('boxoffice.timezone'))->format('Ymd-His');
            $response->headers->set('Content-Disposition', self::stamped($disposition, $stamp));
        }

        return $response;
    }

    public static function stamped(string $disposition, string $stamp): string
    {
        return (string) preg_replace(
            '/(filename\*?=(?:utf-8\'\')?"?)([^";]+?)(\.[A-Za-z0-9]+)("?)(?=\s*(?:;|$))/i',
            '${1}${2}-'.$stamp.'${3}${4}',
            $disposition,
        );
    }

    private static function isDocument(Response $response): bool
    {
        $type = strtolower(trim(explode(';', (string) $response->headers->get('Content-Type'))[0]));

        return in_array($type, self::TYPES, true);
    }
}
