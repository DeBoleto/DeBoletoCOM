<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Venues\Models\Escenarios;
use App\Modules\Venues\Models\EscenariosFormatos;
use App\Support\StageMapParser;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Formatos de un recinto editados con el nuevo mapeador visual
 * (resources/js/mapeador). El editor de XML en texto de VenuesController
 * sigue disponible como respaldo.
 */
class FormatMapperController extends Controller
{
    private const MAX_XML_KB = 2048;

    public function create(int $escenario): Response
    {
        return $this->page(Escenarios::query()->activos()->findOrFail($escenario), null);
    }

    public function edit(int $escenario, int $formato): Response
    {
        $venue = Escenarios::query()->activos()->findOrFail($escenario);
        $format = EscenariosFormatos::query()->activos()->where('pk_escenario', $escenario)->findOrFail($formato);

        return $this->page($venue, $format);
    }

    public function store(Request $request, int $escenario): RedirectResponse
    {
        Escenarios::query()->activos()->findOrFail($escenario);
        $validated = $this->validateFormat($request);

        $format = (new EscenariosFormatos)->forceFill([
            'pk_escenario' => $escenario,
            'escenario_formato' => $validated['nombre'],
            'escenario_xml' => $validated['xml'],
            'eliminado' => 0,
        ]);
        $format->save();

        return redirect()
            ->route('admin.venues.formats.mapper', ['escenario' => $escenario, 'formato' => $format->pk_escenario_formato])
            ->with('success', "Formato {$format->escenario_formato} creado.");
    }

    public function update(Request $request, int $escenario, int $formato): RedirectResponse
    {
        $format = EscenariosFormatos::query()->activos()->where('pk_escenario', $escenario)->findOrFail($formato);
        $validated = $this->validateFormat($request);

        $format->forceFill(['escenario_formato' => $validated['nombre'], 'escenario_xml' => $validated['xml']])->save();

        return back()->with('success', "Formato {$format->escenario_formato} guardado.");
    }

    private function page(Escenarios $venue, ?EscenariosFormatos $format): Response
    {
        return Inertia::render('Admin/Venues/Mapper', [
            'venue' => [
                'id' => $venue->pk_escenario,
                'name' => $venue->escenario,
                'image' => $venue->escenario_imagen
                    ? Storage::disk(config('boxoffice.images_disk'))->url(config('boxoffice.venue_images_dir').'/'.$venue->escenario_imagen)
                    : null,
            ],
            'format' => $format ? [
                'id' => $format->pk_escenario_formato,
                'name' => $format->escenario_formato,
                'xml' => (string) $format->escenario_xml,
            ] : null,
        ]);
    }

    private function validateFormat(Request $request): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'xml' => ['required', 'string', 'max:'.(self::MAX_XML_KB * 1024), $this->validStageXml()],
        ]);
    }

    private function validStageXml(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            try {
                StageMapParser::parseXml((string) $value);
            } catch (\Throwable) {
                $fail('El XML del mapa no es válido.');
            }
        };
    }
}
