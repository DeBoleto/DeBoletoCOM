<?php

namespace App\Http\Middleware;

use App\Modules\Checkout\Tracking\MetaTracker;
use App\Modules\Users\Models\Usuarios;
use App\Support\LaunchIntro;
use App\Support\Seo\SeoMeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Páginas que los buscadores pueden indexar; el resto (checkout, perfil,
     * taquilla, admin, login) sale con noindex.
     */
    private const INDEXABLE_ROUTES = ['home', 'event.detail', 'venue.detail', 'buscar', 'about', 'refunds.index', 'legal.terms', 'legal.privacy', 'legal.defender'];

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'deboletoUrl' => config('app.deboleto_url'),
            // Carpeta pública de las fotos de vista del escenario (seat.view / section.view del mapa).
            'stageViewsUrl' => Storage::disk(config('boxoffice.images_disk'))->url(config('boxoffice.stage_view_images_dir')).'/',
            'seo' => fn () => SeoMeta::defaults()
                ->indexable($request->routeIs(...self::INDEXABLE_ROUTES))
                ->toArray(),
            'customer' => fn () => $this->customer(),
            'metaPixel' => fn () => app(MetaTracker::class)->pull(),
            'launchIntro' => fn () => LaunchIntro::forRequest($request),
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'registration_required' => (bool) $request->session()->get('registration_required'),
                'auth_required' => (bool) $request->session()->get('auth_required'),
            ],
        ];
    }

    /**
     * Cliente con sesión en el sitio público (tabla usuarios).
     */
    private function customer(): ?array
    {
        $customer = Auth::guard('customer')->user();

        if (! $customer instanceof Usuarios) {
            return null;
        }

        return [
            'id' => $customer->pk_usuario,
            'name' => $customer->nombre,
            'fullName' => $customer->nombreCompleto(),
            'email' => $customer->correo,
            'phone' => $customer->telefono,
        ];
    }
}
