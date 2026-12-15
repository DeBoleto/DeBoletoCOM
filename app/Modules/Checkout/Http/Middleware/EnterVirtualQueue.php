<?php

namespace App\Modules\Checkout\Http\Middleware;

use App\Modules\Checkout\Queue\VirtualQueue;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Elegir asientos de un evento con fila virtual requiere un pase vigente.
 * Sin él, la página manda a la sala de espera y las llamadas JSON responden
 * 429 con la dirección de la sala. Si Redis no responde, se deja pasar.
 */
class EnterVirtualQueue
{
    public const COOKIE_MINUTES = 720;

    private const SEAT_PAGES = '#^/(eventos/mapa/\d+|checkoutprocess/[^/]+)/?$#';

    public function __construct(private readonly VirtualQueue $queue) {}

    public static function cookieName(int $eventId): string
    {
        return "vq_{$eventId}";
    }

    public static function cookie(int $eventId, string $token): Cookie
    {
        return cookie(self::cookieName($eventId), $token, self::COOKIE_MINUTES);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $eventId = $this->eventId($request);
        $pass = $eventId === null ? null : rescue(fn () => $this->queue->settings($eventId) === null
            ? null
            : $this->queue->enter($eventId, $request->cookie(self::cookieName($eventId))));

        if ($pass === null) {
            return $next($request);
        }

        if ($pass['status'] === 'active') {
            $response = $next($request);
            $response->headers->setCookie(self::cookie($eventId, $pass['token']));

            return $response;
        }

        if (($destination = $this->destination($request)) !== null) {
            $request->session()->put(self::destinationKey($eventId), $destination);
        }

        $url = route('checkout.queue', $eventId);
        $response = $request->expectsJson() && ! $request->hasHeader('X-Inertia')
            ? response()->json(['code' => 'VIRTUAL_QUEUE', 'message' => 'Hay fila para comprar este evento.', 'redirect' => $url], 429)
            : redirect()->to($url);

        return $response->withCookie(self::cookie($eventId, $pass['token']));
    }

    public static function destinationKey(int $eventId): string
    {
        return "virtual_queue.{$eventId}";
    }

    /**
     * Página de asientos a la que volver tras la fila: la pedida o, en las
     * llamadas del mapa (JSON), la página del mapa desde la que se hicieron.
     */
    private function destination(Request $request): ?string
    {
        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            return $request->getRequestUri();
        }

        $referer = parse_url((string) $request->headers->get('referer'));

        if (($referer['host'] ?? null) !== $request->getHost() || ! preg_match(self::SEAT_PAGES, $referer['path'] ?? '')) {
            return null;
        }

        return $referer['path'].(isset($referer['query']) ? '?'.$referer['query'] : '');
    }

    private function eventId(Request $request): ?int
    {
        $event = $request->route('evento');

        if (is_numeric($event)) {
            return (int) $event;
        }

        $slug = $request->route('slug');

        return is_string($slug) ? rescue(fn () => $this->queue->eventForSlug($slug)) : null;
    }
}
