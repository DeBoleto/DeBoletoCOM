<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Seo\SeoMeta;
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

    public function index(): JsonResponse
    {
        $categories = $this->groupedCategories();

        return response()->json($categories);
    }

    public function show(Request $request): Response
    {
        $slug = $request->query('categoria');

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
            'category' => $category ? [
                'slug' => $category['slug'],
                'name' => $category['name'],
                'image' => $category['image'],
                'count' => $events->count(),
            ] : null,
            'events' => $events
                ->sortBy(fn ($e) => $this->sortableDate($e['fecha'] ?? ''))
                ->values()
                ->map(fn ($e) => $this->transformEvent($e))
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
            'dateISO' => $this->sortableDate($fecha),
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
