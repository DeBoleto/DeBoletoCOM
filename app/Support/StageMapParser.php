<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;

class StageMapParser
{
    public const ACCESSIBLE_SEAT = 'disability';

    /**
     * Íconos que el mapeador puede poner a los asientos de una fila o sección
     * (icon="…"). Los dibuja resources/js/components/seat-map/seatIcons.js.
     */
    public const SEAT_ICONS = ['accesible', 'acompanante', 'estrella', 'corona', 'corazon', 'vista_limitada', 'aviso'];

    public static function parse(string $path, array $zones = []): array
    {
        $xml = simplexml_load_file($path, null, LIBXML_NONET);

        if ($xml === false) {
            throw new RuntimeException('No se pudo leer el mapa del escenario.');
        }

        return self::build($xml, $zones, fn (int $index) => self::demoStatus($index));
    }

    /**
     * Interpreta el XML del mapa guardado en base de datos (escenario_xml).
     * Todos los asientos inician como disponibles; el estado real se resuelve
     * después contra los boletos emitidos.
     */
    public static function parseXml(string $xml, array $zones = []): array
    {
        $document = trim($xml) === '' ? false : simplexml_load_string($xml, null, LIBXML_NONET | LIBXML_NOCDATA);

        if ($document === false) {
            throw new RuntimeException('El mapa del escenario no es un XML válido.');
        }

        return self::build($document, $zones, fn () => 'disponible');
    }

    private static function build(SimpleXMLElement $xml, array $zones, callable $statusFor): array
    {
        $seatIndex = 0;
        $sectionIndex = 0;
        $sections = [];

        foreach ($xml->sections->section as $section) {
            $localityId = (string) $section['locality_id'];
            $sectionIcon = self::icon($section['icon'] ?? null);
            // Vista del escenario: archivo de la foto (asiento → fila → sección).
            $sectionView = self::view($section);
            $rows = [];
            $tables = self::tables($section);
            $chairs = [];

            if (isset($section->rows)) {
                foreach ($section->rows->row as $row) {
                    $seats = [];
                    $rowY = (int) $row['y'];
                    $tableId = trim((string) ($row['table'] ?? ''));
                    // icon="none" en la fila le quita el ícono de la sección.
                    $rowIcon = trim((string) ($row['icon'] ?? '')) === 'none' ? null : (self::icon($row['icon'] ?? null) ?? $sectionIcon);
                    $rowView = self::view($row) ?? $sectionView;
                    // Sillas de una mesa que se vende completa: lo que se elige es la mesa.
                    $wholeTable = $tableId !== '' && ($tables[$tableId]['sale'] ?? 'seat') === 'table' ? $tableId : null;

                    foreach ($row->seat as $seat) {
                        $seatId = (string) $seat['seat_id'];
                        $accessible = $seatId === self::ACCESSIBLE_SEAT;
                        $seatView = self::view($seat) ?? $rowView;

                        $seats[] = [
                            'id' => $accessible ? self::ACCESSIBLE_SEAT.'-'.$seatIndex : $seatId,
                            'x' => (int) $seat['x'],
                            'y' => $rowY,
                            ...self::exactPosition($seat),
                            'status' => $accessible ? 'no_disponible' : $statusFor($seatIndex),
                            'selectable' => ! $accessible,
                            ...($wholeTable !== null ? ['table' => $wholeTable] : []),
                            ...($seatView !== null ? ['view' => $seatView] : []),
                        ];

                        if ($tableId !== '' && ! $accessible) {
                            $chairs[$tableId][] = $seatId;
                        }

                        $seatIndex++;
                    }

                    $rows[] = [
                        'y' => $rowY,
                        'fila' => (string) $row['fila'],
                        'orientation' => (string) $row['orientation'] === 'vertical' ? 'vertical' : 'horizontal',
                        'seats' => $seats,
                        ...($tableId !== '' ? ['table' => $tableId] : []),
                        ...($rowIcon !== null ? ['icon' => $rowIcon] : []),
                        ...(self::isCourtesy($row) ? ['courtesy' => true] : []),
                    ];
                }
            }

            $labels = [];

            if (isset($section->labels)) {
                foreach ($section->labels->label as $label) {
                    $labels[] = [
                        'name' => (string) $label['name'],
                        'x' => (int) $label['x'],
                        'y' => (int) $label['y'],
                        ...self::exactPosition($label),
                        ...(self::isCourtesy($label) ? ['courtesy' => true] : []),
                    ];
                }
            }

            $stage = null;

            if (isset($section->stage_location)) {
                $stage = [
                    'x1' => (int) $section->stage_location['x1'],
                    'y1' => (int) $section->stage_location['y1'],
                    'x2' => (int) $section->stage_location['x2'],
                    'y2' => (int) $section->stage_location['y2'],
                ];
            }

            $polygon = [];
            $areaColor = (string) ($section['color'] ?? '#cccccc');
            $areaName = '';
            $areaHidden = false;

            if (isset($section->area)) {
                $areaColor = (string) ($section->area['color'] ?: $areaColor);
                $areaName = (string) ($section->area['name'] ?? '');
                $areaHidden = strtolower(trim((string) ($section->area['hide_color'] ?? ''))) === 'true';

                foreach ($section->area->vertex as $vertex) {
                    $polygon[] = [
                        'x' => (int) $vertex['x'],
                        'y' => (int) $vertex['y'],
                    ];
                }
            }

            $sections[] = [
                'key' => (string) $sectionIndex,
                'name' => (string) $section['name'],
                'sectionId' => (string) $section['section_id'],
                'localityId' => $localityId,
                'color' => (string) ($section['color'] ?? '#cccccc'),
                'areaName' => $areaName,
                'areaColor' => $areaColor,
                'areaHidden' => $areaHidden,
                'icon' => $sectionIcon,
                ...($sectionView !== null ? ['view' => $sectionView] : []),
                'polygon' => $polygon,
                'stage' => $stage,
                'labels' => $labels,
                'rows' => $rows,
                'tables' => array_values(array_filter(array_map(
                    fn (array $table) => $table + ['seats' => $chairs[$table['id']] ?? []],
                    $tables,
                ), fn (array $table) => $table['seats'] !== [])),
                'capacity' => isset($section['capacity']) ? (int) $section['capacity'] : null,
                // web="false": la sección solo se vende en taquilla.
                'web' => strtolower(trim((string) ($section['web'] ?? ''))) !== 'false',
                'offset' => [
                    'x' => (int) ($section['numx'] ?? 0),
                    'y' => (int) ($section['num'] ?? 0),
                ],
                // Grados que se giran los asientos en el mapa completo (editor v2).
                'rotation' => (float) ($section['rotation'] ?? 0),
                'fit' => self::seatFit($section),
                'price' => self::matchPrice($localityId, $zones),
            ];
            $sectionIndex++;
        }

        return [
            'canvas' => (int) ($xml->image['size'] ?? 2000),
            'mainStage' => self::mainStage($xml),
            'objects' => self::objects($xml),
            'sections' => $sections,
        ];
    }

    /**
     * Mapa sin las filas marcadas en el mapeador como solo para cortesías
     * (row@courtesy="true"), ni sus etiquetas o sillas de mesa. Una sección que
     * se queda sin filas desaparece. Así lo ven la web y la taquilla; solo el
     * panel de cortesías ve el mapa completo (SaleCatalog::stage).
     */
    public static function withoutCourtesyRows(array $stage): array
    {
        $sections = [];

        foreach ($stage['sections'] ?? [] as $section) {
            $hidden = [];
            $rows = [];

            foreach ($section['rows'] as $row) {
                if ($row['courtesy'] ?? false) {
                    foreach ($row['seats'] as $seat) {
                        $hidden[(string) $seat['id']] = true;
                    }

                    continue;
                }

                $rows[] = $row;
            }

            if ($hidden === []) {
                $sections[] = $section;

                continue;
            }

            if ($rows === [] && $section['capacity'] === null) {
                continue;
            }

            $section['rows'] = $rows;
            $section['labels'] = array_values(array_filter($section['labels'], fn (array $label) => ! ($label['courtesy'] ?? false)));
            $section['tables'] = array_values(array_filter(array_map(function (array $table) use ($hidden) {
                $table['seats'] = array_values(array_filter($table['seats'], fn ($seat) => ! isset($hidden[(string) $seat])));

                return $table;
            }, $section['tables']), fn (array $table) => $table['seats'] !== []));
            $sections[] = $section;
        }

        $stage['sections'] = $sections;

        return $stage;
    }

    private static function isCourtesy(SimpleXMLElement $element): bool
    {
        return strtolower(trim((string) ($element['courtesy'] ?? ''))) === 'true';
    }

    /**
     * Ícono conocido (SEAT_ICONS) o null.
     */
    /**
     * Nombre del archivo de la vista del escenario (atributo view), o null.
     */
    private static function view(SimpleXMLElement $element): ?string
    {
        $view = trim((string) ($element['view'] ?? ''));

        return $view === '' ? null : $view;
    }

    private static function icon(mixed $value): ?string
    {
        $icon = strtolower(trim((string) ($value ?? '')));

        return in_array($icon, self::SEAT_ICONS, true) ? $icon : null;
    }

    /**
     * Mesas de la sección (<tables>, las escribe el editor de mapas): forma,
     * sillas y si se venden por silla ("seat") o completas ("table").
     *
     * @return array<string, array{id: string, shape: string, chairs: int, sale: string}>
     */
    private static function tables(SimpleXMLElement $section): array
    {
        $tables = [];

        if (! isset($section->tables)) {
            return $tables;
        }

        foreach ($section->tables->table as $table) {
            $id = trim((string) $table['table_id']);

            if ($id === '') {
                continue;
            }

            $tables[$id] = [
                'id' => $id,
                'shape' => (string) $table['shape'] === 'rect' ? 'rect' : 'round',
                'chairs' => (int) $table['chairs'],
                'sale' => (string) $table['sale'] === 'table' ? 'table' : 'seat',
            ];
        }

        return $tables;
    }

    /**
     * Escenario principal (<main_stage>) en px del mapa general. Los mapas
     * anteriores no lo traen y el mapa de zonas lo calcula.
     */
    private static function mainStage(SimpleXMLElement $xml): ?array
    {
        if (! isset($xml->main_stage)) {
            return null;
        }

        $width = (int) $xml->main_stage['width'];
        $height = (int) $xml->main_stage['height'];

        if ($width <= 0 || $height <= 0) {
            return null;
        }

        $stage = [
            'x' => (int) $xml->main_stage['x'],
            'y' => (int) $xml->main_stage['y'],
            'width' => $width,
            'height' => $height,
            // label="" = escenario sin texto; sin el atributo (mapas anteriores), ESCENARIO.
            'label' => isset($xml->main_stage['label']) ? trim((string) $xml->main_stage['label']) : 'ESCENARIO',
            ...self::shapePoints($xml->main_stage),
        ];

        if (isset($stage['points'])) {
            return $stage;
        }

        $points = self::outline(
            $stage,
            (string) $xml->main_stage['shape'] === 'ellipse',
            (float) ($xml->main_stage['rotation'] ?? 0),
        );

        return $points === null ? $stage : [...$stage, ...self::boundingBox($points), 'points' => $points];
    }

    /**
     * Contorno de un escenario ovalado o girado, para que el mapa lo dibuje
     * como forma libre. Un rectángulo sin giro se queda como caja.
     *
     * @param  array{x: int, y: int, width: int, height: int}  $box
     * @return list<array{x: int, y: int}>|null
     */
    private static function outline(array $box, bool $ellipse, float $rotation): ?array
    {
        if (! $ellipse && abs($rotation) < 0.05) {
            return null;
        }

        $cx = $box['x'] + $box['width'] / 2;
        $cy = $box['y'] + $box['height'] / 2;
        $corners = $ellipse
            ? array_map(fn (int $i) => [cos($i * M_PI / 24) * $box['width'] / 2, sin($i * M_PI / 24) * $box['height'] / 2], range(0, 47))
            : [[-$box['width'] / 2, -$box['height'] / 2], [$box['width'] / 2, -$box['height'] / 2], [$box['width'] / 2, $box['height'] / 2], [-$box['width'] / 2, $box['height'] / 2]];
        $angle = deg2rad($rotation);

        return array_map(fn (array $p) => [
            'x' => (int) round($cx + $p[0] * cos($angle) - $p[1] * sin($angle)),
            'y' => (int) round($cy + $p[0] * sin($angle) + $p[1] * cos($angle)),
        ], $corners);
    }

    /**
     * @param  list<array{x: int, y: int}>  $points
     * @return array{x: int, y: int, width: int, height: int}
     */
    private static function boundingBox(array $points): array
    {
        $xs = array_column($points, 'x');
        $ys = array_column($points, 'y');

        return ['x' => min($xs), 'y' => min($ys), 'width' => max(1, max($xs) - min($xs)), 'height' => max(1, max($ys) - min($ys))];
    }

    /**
     * Escenario u objeto de forma libre (points="x,y x,y …", lo escribe el
     * mapeador): se dibuja con esos puntos; x, y, width y height son la caja
     * que los envuelve.
     *
     * @return array{points?: list<array{x: int, y: int}>}
     */
    private static function shapePoints(SimpleXMLElement $element): array
    {
        $points = [];

        foreach (preg_split('/\s+/', trim((string) ($element['points'] ?? ''))) ?: [] as $pair) {
            $xy = explode(',', $pair);

            if (count($xy) === 2 && is_numeric($xy[0]) && is_numeric($xy[1])) {
                $points[] = ['x' => (int) round((float) $xy[0]), 'y' => (int) round((float) $xy[1])];
            }
        }

        return count($points) >= 3 ? ['points' => $points] : [];
    }

    /**
     * Objetos del recinto (<objects>: barras, baños, entradas, textos…) en px
     * del mapa general. Solo se dibujan; no se venden.
     */
    private static function objects(SimpleXMLElement $xml): array
    {
        if (! isset($xml->objects)) {
            return [];
        }

        $objects = [];

        foreach ($xml->objects->object as $object) {
            $width = (int) $object['width'];
            $height = (int) $object['height'];

            if ($width <= 0 || $height <= 0) {
                continue;
            }

            $objects[] = [
                'kind' => (string) ($object['kind'] ?? 'otro'),
                'shape' => (string) $object['shape'] === 'ellipse' ? 'ellipse' : 'rect',
                'x' => (int) $object['x'],
                'y' => (int) $object['y'],
                'width' => $width,
                'height' => $height,
                'rotation' => (float) ($object['rotation'] ?? 0),
                'label' => trim((string) $object['label']),
                'color' => (string) ($object['color'] ?? '') ?: '#7048e8',
                ...self::shapePoints($object),
            ];
        }

        return $objects;
    }

    /**
     * Posición exacta (px del mapa general) de un asiento o etiqueta de una
     * fila curva o en V (editor v2: px/py). Sin ella el mapa usa la celda.
     *
     * @return array{px?: float, py?: float}
     */
    private static function exactPosition(SimpleXMLElement $element): array
    {
        $px = trim((string) ($element['px'] ?? ''));
        $py = trim((string) ($element['py'] ?? ''));

        if (! is_numeric($px) || ! is_numeric($py)) {
            return [];
        }

        return ['px' => round((float) $px, 1), 'py' => round((float) $py, 1)];
    }

    /**
     * Ajuste de los asientos al área (editor v2: seat_scale, fit_x, fit_y):
     * cada asiento sin ajustar p (px del mapa) se dibuja en scale·p + (x, y)
     * con su tamaño multiplicado por scale.
     *
     * @return array{scale: float, x: float, y: float}|null
     */
    private static function seatFit(SimpleXMLElement $section): ?array
    {
        $scale = trim((string) ($section['seat_scale'] ?? ''));
        $x = trim((string) ($section['fit_x'] ?? ''));
        $y = trim((string) ($section['fit_y'] ?? ''));

        if (! is_numeric($scale) || ! is_numeric($x) || ! is_numeric($y) || (float) $scale <= 0) {
            return null;
        }

        return ['scale' => (float) $scale, 'x' => (float) $x, 'y' => (float) $y];
    }

    private static function matchPrice(string $localityId, array $zones): ?array
    {
        foreach ($zones as $zone) {
            if ((string) ($zone['id'] ?? '') !== $localityId) {
                continue;
            }

            return [
                'name' => (string) ($zone['name'] ?? ''),
                'originalPrice' => isset($zone['originalPrice']) ? (float) $zone['originalPrice'] : null,
                'discountPrice' => isset($zone['discountPrice']) ? (float) $zone['discountPrice'] : null,
                'hasPromotion' => (bool) ($zone['hasPromotion'] ?? false),
            ];
        }

        return null;
    }

    private static function demoStatus(int $index): string
    {
        return match ($index % 11) {
            0 => 'vendido',
            1 => 'no_disponible',
            2 => 'en_proceso',
            default => 'disponible',
        };
    }
}
