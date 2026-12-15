<?php

namespace App\Modules\Checkout\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Checkout\Http\Middleware\EnterVirtualQueue;
use App\Modules\Checkout\Queue\VirtualQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sala de espera de la fila virtual (compra/fila/{evento}). Solo lee Redis:
 * la página consulta el turno cada pocos segundos y, al recibir el pase,
 * vuelve a donde el cliente quería entrar.
 */
class VirtualQueueController extends Controller
{
    public function __construct(private readonly VirtualQueue $queue) {}

    public function show(Request $request, int $evento): Response
    {
        $settings = $this->queue->settings($evento);

        if ($settings === null) {
            return redirect()->to($this->destination($request, $evento));
        }

        $pass = $this->queue->enter($evento, $request->cookie(EnterVirtualQueue::cookieName($evento)));

        if ($pass['status'] === 'active') {
            return redirect()->to($this->destination($request, $evento))
                ->withCookie(EnterVirtualQueue::cookie($evento, $pass['token']));
        }

        return Inertia::render('Checkout/Queue', [
            'event' => ['id' => $evento, 'name' => $settings['name']],
            'turn' => $this->turn($pass, $settings['rate']),
            'pollSeconds' => (int) config('checkout.virtual_queue.poll_seconds', 10),
            'limits' => [
                'accessMinutes' => (int) config('checkout.virtual_queue.access_minutes', 15),
                'abandonMinutes' => (int) ceil((int) config('checkout.virtual_queue.abandon_seconds', 180) / 60),
            ],
        ])->toResponse($request)->withCookie(EnterVirtualQueue::cookie($evento, $pass['token']));
    }

    public function status(Request $request, int $evento): JsonResponse
    {
        $settings = $this->queue->settings($evento);
        $pass = $settings === null ? null : $this->queue->enter($evento, $request->cookie(EnterVirtualQueue::cookieName($evento)));

        if ($pass === null || $pass['status'] === 'active') {
            $response = response()->json(['status' => 'active', 'redirect' => $this->destination($request, $evento)]);

            return $pass === null ? $response : $response->withCookie(EnterVirtualQueue::cookie($evento, $pass['token']));
        }

        return response()->json(['status' => 'waiting'] + $this->turn($pass, $settings['rate']))
            ->withCookie(EnterVirtualQueue::cookie($evento, $pass['token']));
    }

    /**
     * @param  array{ahead: int, number: int, serving: int}  $pass
     * @return array{ahead: int, minutes: int, number: int, serving: int}
     */
    private function turn(array $pass, int $rate): array
    {
        return [
            'ahead' => $pass['ahead'],
            'minutes' => max(1, (int) ceil(($pass['ahead'] + 1) / max(1, $rate))),
            'number' => $pass['number'],
            'serving' => $pass['serving'],
        ];
    }

    /**
     * Página de asientos a la que iba el visitante. No se borra al leerla: si
     * la redirección falla y vuelve a la sala, regresa al mismo lugar. Sin
     * ella, el mapa del evento (que manda al proceso por zonas si no hay mapa).
     */
    private function destination(Request $request, int $evento): string
    {
        $url = $request->session()->get(EnterVirtualQueue::destinationKey($evento));

        if (is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }

        return route('checkout.map', $evento);
    }
}
