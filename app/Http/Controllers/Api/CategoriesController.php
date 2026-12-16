<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Events\Support\EventPromotions;
use App\Support\Seo\SeoMeta;
use App\Support\TopSelling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Inertia\Inertia;
use Inertia\Response;

class CategoriesController extends Controller
{
    private const REDIS_KEY = 'eventos_por_categoria';

    // Catálogo de categorías agrupadas por nombre, con su ícono de Lucide (lo ponen el
    // organizador y deboletoadmin): [{nombre, url, ids, icono}].
    private const CATALOG_KEY = 'categorias_unicas';

    // Eventos activos: la misma fuente de las secciones del inicio.
    private const ACTIVE_KEY = 'eventos_activos_app';

    // "Ver todos" de cada sección del inicio (/buscar?filtro=...).
    private const LISTINGS = [
        'populares' => ['name' => 'Lo más vendido', 'description' => 'Los eventos con más venta de ayer y después todos los demás.'],
        'proximos' => ['name' => 'Próximos Eventos', 'description' => 'Todos los eventos, de la fecha más cercana a la más lejana.'],
        'promociones' => ['name' => 'Promociones', 'description' => 'Eventos con 2x1, 3x2 y descuentos.'],
    ];

    public function index(): JsonResponse
    {
        $categories = $this->groupedCategories();

        return response()->json($categories);
    }

    public function show(Request $request): Response
    {
        $slug = $request->query('categoria');
        $filter = $slug ? null : $request->query('filtro');

        if ($filter !== null) {
            return $this->showListing((string) $filter);
        }

        $grouped = $this->groupedEvents();

        $category = null;
        $events = [];

        if ($slug) {
            $category = $this->findCategory($grouped, $slug);

            abort_unless($category, 404);

            $events = $grouped[$category['name']] ?? [];
        } else {
            $events = collect($grouped)->flatten(1)->all();
        }

        $events = collect($events);

        $count = $events->count();

        $seo = ($category
            ? SeoMeta::make(
                "Boletos de {$category['name']}",
                "Eventos de {$category['name']}: {$count} ".($count === 1 ? 'evento' : 'eventos').' próximos. Compra tus boletos en línea.',
            )
                ->url(route('buscar', ['categoria' => $category['slug']]))
                ->image($category['image'] ?: null)
            : SeoMeta::make('Todos los eventos', 'Explora todos los eventos próximos y filtra por ciudad, estado, mes y precio.')
                ->url(route('buscar'))
        )->toArray();

        return Inertia::render('CategorySearch', [
            'seo' => $seo,
            'listing' => null,
            'category' => $category ? [
                'slug' => $category['slug'],
                'name' => $category['name'],
                'image' => $category['image'],
                'count' => $events->count(),
            ] : null,
            'events' => $events
                ->sortBy(fn ($e) => $this->dateKey($e))
                ->values()
                ->map(fn ($e) => $this->transformEvent($e))
                ->all(),
            'facets' => $this->buildFacets($events),
        ]);
    }

    private function showListing(string $filter): Response
    {
        abort_unless(isset(self::LISTINGS[$filter]), 404);

        $listing = self::LISTINGS[$filter];
        $raw = Redis::get(self::ACTIVE_KEY);
        $events = $raw ? json_decode($raw, true) : [];
        $events = is_array($events) ? $events : [];

        $promotions = app(EventPromotions::class)->labels($events);

        $events = collect($events)
            ->filter(fn ($e) => is_array($e))
            ->when($filter === 'promociones', fn ($events) => $events
                ->filter(fn ($e) => isset($promotions[(int) ($e['id'] ?? 0)])))
            ->sortBy(fn ($e) => $filter === 'populares'
                ? [TopSelling::rank($e) === null, TopSelling::rank($e) ?? 0, $this->dateKey($e)]
                : $this->dateKey($e))
            ->values();

        return Inertia::render('CategorySearch', [
            'seo' => SeoMeta::make($listing['name'], $listing['description'])
                ->url(route('buscar', ['filtro' => $filter]))
                ->toArray(),
            'listing' => [
                'slug' => $filter,
                'name' => $listing['name'],
                'image' => $events->isNotEmpty() ? $this->resolveImage((string) ($events->first()['imagen'] ?? '')) : null,
            ],
            'category' => null,
            'events' => $events
                ->map(fn ($e) => [
                    ...$this->transformEvent($e),
                    'promotion' => $promotions[(int) ($e['id'] ?? 0)] ?? null,
                ])
                ->all(),
            'facets' => $this->buildFacets($events),
        ]);
    }

    /**
     * Categorías con eventos para el inicio, de la que tiene más eventos a la que menos.
     *
     * @return list<array{slug: string, name: string, image: string, count: int, icon: string}>
     */
    public function homeCategories(): array
    {
        return $this->groupedCategories();
    }

    /**
     * Slugs de las categorías con eventos, para el sitemap.
     *
     * @return list<string>
     */
    public function sitemapSlugs(): array
    {
        return collect($this->groupedCategories())->pluck('slug')->filter()->unique()->values()->all();
    }

    private function groupedCategories(): array
    {
        $icons = $this->categoryIcons();

        return collect($this->groupedEvents())
            ->filter(fn ($group) => is_array($group) && count($group) > 0)
            ->map(function ($group, $name) use ($icons) {
                $representative = $group[0] ?? [];

                return [
                    'slug' => $this->slugify($name),
                    'name' => $name,
                    'image' => $this->resolveImage($representative['imagen'] ?? ''),
                    'count' => count($group),
                    'icon' => $icons[mb_strtoupper(trim((string) $name))] ?? '',
                ];
            })
            ->values()
            ->sortByDesc(fn ($category) => $category['count'])
            ->values()
            ->all();
    }

    private function findCategory(array $grouped, string $slug): ?array
    {
        foreach ($grouped as $name => $group) {
            if (is_array($group) && count($group) > 0 && $this->slugify($name) === $slug) {
                $representative = $group[0];

                return [
                    'slug' => $slug,
                    'name' => $name,
                    'image' => $this->resolveImage($representative['imagen'] ?? ''),
                    'count' => count($group),
                ];
            }
        }

        return null;
    }

    private function buildFacets($events): array
    {
        return [
            'cities' => $events->pluck('ciudad')->map(fn ($c) => trim((string) $c))->filter()->unique()->values()->all(),
            'states' => $events->pluck('estado')->map(fn ($s) => trim((string) $s))->filter()->unique()->values()->all(),
            'months' => $events->pluck('fecha')->map(function ($fecha) {
                $parts = explode(' ', trim((string) $fecha));

                return $parts[1] ?? null;
            })->filter()->unique()->values()->all(),
            'priceMin' => (float) $events->min('desde'),
            'priceMax' => (float) $events->max('desde'),
        ];
    }

    /**
     * Ícono de cada categoría por su nombre en mayúsculas (categorias_unicas).
     *
     * @return array<string, string>
     */
    private function categoryIcons(): array
    {
        $raw = Redis::get(self::CATALOG_KEY);
        $catalog = $raw ? json_decode($raw, true) : [];

        return collect(is_array($catalog) ? $catalog : [])
            ->filter(fn ($category) => is_array($category) && trim((string) ($category['icono'] ?? '')) !== '')
            ->mapWithKeys(fn ($category) => [
                mb_strtoupper(trim((string) ($category['nombre'] ?? ''))) => trim((string) $category['icono']),
            ])
            ->all();
    }

    private function groupedEvents(): array
    {
        $raw = Redis::get(self::REDIS_KEY);
        $events = $raw ? json_decode($raw, true) : [];

        return is_array($events) ? $events : [];
    }

    private function transformEvent(array $event): array
    {
        $price = (float) ($event['desde'] ?? 0);
        $fecha = trim($event['fecha'] ?? '');
        $parts = explode(' ', $fecha);

        return [
            'id' => $event['id'] ?? 0,
            'slug' => $event['url'] ?? '',
            'title' => $event['evento'] ?? '',
            'image' => $this->resolveImage($event['imagen'] ?? ''),
            'date' => $fecha,
            'dateISO' => $this->dateKey($event),
            'month' => $parts[1] ?? '',
            'price' => $price,
            'priceFormatted' => $this->formatPrice($event['desde'] ?? null),
            'city' => trim($event['ciudad'] ?? ''),
            'state' => trim($event['estado'] ?? ''),
            'venue' => trim($event['escenario'] ?? ''),
            'artist' => null,
            'availability' => ($event['venta_web'] ?? true) ? 'available' : 'sold-out',
        ];
    }

    private function resolveImage(string $imagen): string
    {
        if (empty($imagen)) {
            return '/events/concert-01.png';
        }

        if (str_contains($imagen, '/')) {
            return $imagen;
        }

        return config('app.deboleto_url').'/images/eventos/'.$imagen;
    }

    private function formatPrice($desde): string
    {
        if ($desde === null || $desde === '') {
            return '';
        }

        if (is_string($desde) && str_starts_with($desde, '$')) {
            return $desde;
        }

        $num = (float) $desde;

        if ($num <= 0) {
            return '';
        }

        return '$'.($num >= 1000
            ? number_format($num, 0, '.', ',')
            : number_format($num, 0));
    }

    private function dateKey(array $event): string
    {
        $next = trim((string) ($event['fecha_proxima'] ?? ''));

        return $next !== '' ? $next : $this->sortableDate(trim((string) ($event['fecha'] ?? '')));
    }

    private function sortableDate(string $fecha): string
    {
        $parts = explode(' ', trim($fecha));

        if (count($parts) < 2) {
            return $fecha;
        }

        $months = ['ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];
        $day = (int) $parts[0];
        $month = array_search(mb_strtoupper($parts[1]), $months);

        if ($month === false) {
            return $fecha;
        }

        return sprintf('%04d-%02d-%02d', (int) date('Y'), $month + 1, $day);
    }

    private function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'ñ', 'ü', 'Á', 'É', 'Í', 'Ó', 'Ú', 'Ñ', 'Ü'],
            ['a', 'e', 'i', 'o', 'u', 'n', 'u', 'a', 'e', 'i', 'o', 'u', 'n', 'u'],
            $text
        );
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);

        return trim($text, '-');
    }
}
