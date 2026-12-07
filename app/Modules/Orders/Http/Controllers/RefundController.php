<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Http\Requests\RefundRequestForm;
use App\Modules\Orders\Services\RefundRequests;
use App\Support\Seo\SeoMeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Página pública de reembolsos: valida la compra, recibe los datos bancarios
 * y deja consultar el estado de la solicitud.
 */
class RefundController extends Controller
{
    private const ELIGIBLE = 'refunds.eligible';

    private const TRACKED = 'refunds.tracked';

    public function __construct(private readonly RefundRequests $refunds) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Refunds/Index', [
            'seo' => SeoMeta::make(
                'Reembolsos',
                'Solicita el reembolso de tus boletos de un evento cancelado o consulta el estado de tu solicitud.',
            )->url(route('refunds.index'))->toArray(),
            'tab' => $request->query('pestana') === 'consultar' ? 'track' : 'request',
            'banks' => collect(config('refunds.banks'))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
            'otherBank' => (int) config('refunds.other_bank'),
            'businessDays' => (int) config('refunds.business_days'),
            'purchase' => $this->fromSession($request, self::ELIGIBLE, fn (array $key) => $this->refunds->eligible($key['folio'])),
            'tracked' => $this->fromSession($request, self::TRACKED, fn (array $key) => $this->refunds->status($key['folio'], $key['correo'])),
            'submitted' => $request->session()->get('refunds.submitted'),
        ]);
    }

    public function check(Request $request): RedirectResponse
    {
        $key = $this->lookup($request, withEmail: false);
        $this->refunds->eligible($key['folio']);
        $request->session()->put(self::ELIGIBLE, $key);

        return redirect()->route('refunds.index');
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->session()->forget([self::ELIGIBLE, self::TRACKED]);

        return redirect()->route('refunds.index', $request->boolean('consultar') ? ['pestana' => 'consultar'] : []);
    }

    public function store(RefundRequestForm $request): RedirectResponse
    {
        $key = $request->session()->get(self::ELIGIBLE);
        if (! $key) {
            return redirect()->route('refunds.index')->with('error', 'Valida de nuevo tu folio de compra.');
        }

        $refund = $this->refunds->submit(
            $key['folio'],
            $request->validated(),
            $request->file('ine'),
            $request->file('boletos'),
        );

        $request->session()->forget(self::ELIGIBLE);

        return redirect()->route('refunds.index')->with('refunds.submitted', [
            'folio' => $key['folio'],
            'request' => (int) $refund->pk_reembolso_compra,
            'email' => $refund->email,
        ]);
    }

    public function track(Request $request): RedirectResponse
    {
        $key = $this->lookup($request);
        $this->refunds->status($key['folio'], $key['correo']);
        $request->session()->put(self::TRACKED, $key);

        return redirect()->route('refunds.index', ['pestana' => 'consultar']);
    }

    public function receipt(Request $request): StreamedResponse
    {
        $key = $request->session()->get(self::TRACKED);
        $path = $key ? $this->refunds->receipt($key['folio']) : null;
        abort_unless($path, 404);

        return Storage::disk(config('refunds.disk'))->download($path, 'comprobante-reembolso-'.$key['folio'].'.'.pathinfo($path, PATHINFO_EXTENSION));
    }

    /**
     * @return array{folio: int, correo?: string}
     */
    private function lookup(Request $request, bool $withEmail = true): array
    {
        $data = $request->validate([
            'folio' => ['required', 'integer', 'min:1', 'max:99999999999'],
            ...($withEmail ? ['correo' => ['required', 'email', 'max:100']] : []),
        ], [
            'folio.required' => 'Escribe el folio de tu compra.',
            'folio.integer' => 'El folio solo tiene números.',
            'folio.min' => 'El folio solo tiene números.',
            'folio.max' => 'Revisa el folio de tu compra.',
            'correo.required' => 'Escribe tu correo.',
            'correo.email' => 'Escribe un correo válido.',
        ]);

        return ['folio' => (int) $data['folio'], ...($withEmail ? ['correo' => trim($data['correo'])] : [])];
    }

    private function fromSession(Request $request, string $key, callable $resolve): ?array
    {
        $stored = $request->session()->get($key);
        if (! $stored) {
            return null;
        }

        try {
            return $resolve($stored);
        } catch (ValidationException) {
            $request->session()->forget($key);

            return null;
        }
    }
}
