<?php

namespace App\Modules\BoxOffice\Http\Middleware;

use App\Modules\BoxOffice\Services\CashRegister\CashCutReview;
use App\Modules\BoxOffice\Services\MenuBuilder;
use App\Modules\Users\Models\Usuarios;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comparte con Inertia el usuario y el menú del área del back-office.
 */
class ShareBoxOfficeData
{
    public function __construct(private readonly MenuBuilder $menu) {}

    /**
     * @param  string  $area  Área del back-office (boxoffice | admin); también es el nombre del guard.
     */
    public function handle(Request $request, Closure $next, string $area = 'boxoffice'): Response
    {
        Inertia::share([
            'backoffice' => function () use ($request, $area) {
                /** @var Usuarios|null $user */
                $user = $request->user($area);

                return [
                    'area' => $area,
                    'user' => $user ? [
                        'id' => $user->pk_usuario,
                        'name' => $user->nombreCompleto(),
                        'email' => $user->correo,
                    ] : null,
                    'menu' => $user ? $this->menuFor($user, $area) : [],
                ];
            },
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ]);

        return $next($request);
    }

    /**
     * Los administradores ven "Cortes de caja" en el panel aunque no tengan
     * asignado el privilegio de menú.
     *
     * @return list<array<string, mixed>>
     */
    private function menuFor(Usuarios $user, string $area): array
    {
        $menu = $this->menu->for($user, $area);

        if ($area !== 'admin' || ! $user->isAdministrator()) {
            return $menu;
        }

        $sections = collect($menu)->flatMap(fn (array $category) => array_column($category['items'], 'section'));

        if ($sections->contains(CashCutReview::SECTION)) {
            return $menu;
        }

        $menu[] = [
            'label' => 'Caja',
            'icon' => null,
            'items' => [['label' => 'Cortes de caja', 'url' => '/dashboard/'.CashCutReview::SECTION, 'section' => CashCutReview::SECTION]],
        ];

        return $menu;
    }
}
