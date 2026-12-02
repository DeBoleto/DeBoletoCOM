<?php

namespace App\Modules\BoxOffice\Support;

/**
 * Base de los enlaces que se envían al cliente (boleto digital, registro de
 * bonos): acepta en el .env solo el dominio del ambiente o la ruta completa,
 * y siempre devuelve dominio + ruta + "/" para concatenar el código de la compra.
 */
final class SiteLink
{
    public static function base(?string $url, string $path): string
    {
        $url = rtrim(trim((string) $url), '/');
        $path = '/'.trim($path, '/');

        return (str_ends_with($url, $path) ? $url : $url.$path).'/';
    }
}
