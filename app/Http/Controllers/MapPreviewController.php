<?php

namespace App\Http\Controllers;

use App\Modules\Venues\Models\EscenariosFormatos;
use App\Support\StageMapParser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Vista previa del mapa de un formato de escenario, como se dibuja en la
 * compra web. La abre el editor de mapas de deboletoadmin dentro de una modal
 * con una liga firmada (MAP_PREVIEW_SECRET, compartido con el admin).
 */
class MapPreviewController extends Controller
{
    public function __invoke(Request $request, int $formato): Response
    {
        abort_unless(self::authorized($request, $formato), 403);

        $format = EscenariosFormatos::query()->activos()->with('escenario:pk_escenario,escenario')->findOrFail($formato);
        $stage = null;
        $error = null;

        try {
            $stage = StageMapParser::parseXml((string) $format->escenario_xml);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }

        return Inertia::render('MapPreview', [
            'name' => (string) $format->escenario_formato,
            'venue' => (string) ($format->escenario?->escenario ?? ''),
            'localities' => $format->localities(),
            'stage' => $stage,
            'error' => $error,
        ]);
    }

    public static function signature(int $formato, int $expires): string
    {
        return hash_hmac('sha256', $formato.'.'.$expires, (string) config('services.map_preview.secret'));
    }

    /**
     * Sin secreto configurado solo se permite en el entorno local.
     */
    private static function authorized(Request $request, int $formato): bool
    {
        if ((string) config('services.map_preview.secret') === '') {
            return app()->environment('local');
        }

        $expires = $request->integer('expires');

        return $expires >= now()->timestamp
            && hash_equals(self::signature($formato, $expires), (string) $request->query('signature', ''));
    }
}
