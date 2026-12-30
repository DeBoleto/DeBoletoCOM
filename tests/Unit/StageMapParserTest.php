<?php

namespace Tests\Unit;

use App\Support\StageMapParser;
use App\Support\StageTables;
use PHPUnit\Framework\TestCase;

class StageMapParserTest extends TestCase
{
    private function stage(): array
    {
        return StageMapParser::parse(dirname(__DIR__, 2).'/PosadaConSabor.xml');
    }

    public function test_parses_canvas_and_sections(): void
    {
        $stage = $this->stage();

        $this->assertSame(2000, $stage['canvas']);
        $this->assertCount(5, $stage['sections']);

        $keys = array_column($stage['sections'], 'key');
        $this->assertSame(['0', '1', '2', '3', '4'], $keys);

        $fan = $stage['sections'][0];
        $this->assertSame('ZONA FAN', $fan['name']);
        $this->assertSame('10111', $fan['localityId']);
        $this->assertSame('#016839', $fan['areaColor']);
        $this->assertCount(4, $fan['polygon']);
        $this->assertSame(486, $fan['polygon'][0]['x']);
        $this->assertSame(757, $fan['polygon'][0]['y']);
        $this->assertNotNull($fan['stage']);

        $oro = $stage['sections'][1];
        $this->assertSame('ORO', $oro['name']);
        $this->assertSame('10111', $oro['localityId']);
        $this->assertSame([], $oro['rows']);
        $this->assertSame(492, $oro['polygon'][0]['x']);
        $this->assertSame(266, $oro['polygon'][0]['y']);

        $this->assertSame('13426', $stage['sections'][2]['localityId']);
        $this->assertSame('BALCON 1ER IZQ', $stage['sections'][2]['name']);
        $this->assertSame('BALCON 1ER IZQ', $stage['sections'][4]['name']);
        $this->assertNotSame($stage['sections'][2]['key'], $stage['sections'][4]['key']);
    }

    public function test_zona_fan_seats_skip_missing_e13(): void
    {
        $fan = $this->stage()['sections'][0];
        $ids = [];

        foreach ($fan['rows'] as $row) {
            foreach ($row['seats'] as $seat) {
                $ids[] = $seat['id'];
            }
        }

        $this->assertSame(['A', 'B', 'C', 'D', 'E'], array_column($fan['rows'], 'fila'));
        $this->assertCount(99, $ids);
        $this->assertContains('A1', $ids);
        $this->assertContains('E12', $ids);
        $this->assertContains('E14', $ids);
        $this->assertNotContains('E13', $ids);
        $this->assertSame(4, $fan['rows'][0]['seats'][0]['x']);
        $this->assertSame(4, $fan['rows'][0]['seats'][0]['y']);
    }

    public function test_demo_statuses_cycle_by_index(): void
    {
        $seats = $this->stage()['sections'][0]['rows'][0]['seats'];

        $this->assertSame('vendido', $seats[0]['status']);
        $this->assertSame('no_disponible', $seats[1]['status']);
        $this->assertSame('en_proceso', $seats[2]['status']);
        $this->assertSame('disponible', $seats[3]['status']);
        $this->assertSame('vendido', $seats[11]['status']);
    }

    public function test_matches_price_by_locality_id(): void
    {
        $stage = StageMapParser::parse(dirname(__DIR__, 2).'/PosadaConSabor.xml', [
            [
                'id' => 10111,
                'name' => 'Zona Fan',
                'originalPrice' => 500,
                'discountPrice' => 450,
                'hasPromotion' => true,
            ],
        ]);

        $fanPrice = $stage['sections'][0]['price'];
        $this->assertSame('Zona Fan', $fanPrice['name']);
        $this->assertSame(500.0, $fanPrice['originalPrice']);
        $this->assertSame(450.0, $fanPrice['discountPrice']);
        $this->assertTrue($fanPrice['hasPromotion']);
        $this->assertSame(450.0, $stage['sections'][1]['price']['discountPrice']);
        $this->assertNull($stage['sections'][2]['price']);
        $this->assertNull($this->stage()['sections'][0]['price']);
    }

    public function test_legacy_map_has_no_main_stage(): void
    {
        $stage = $this->stage();

        $this->assertNull($stage['mainStage']);
        $this->assertSame('horizontal', $stage['sections'][0]['rows'][0]['orientation']);
    }

    public function test_reads_main_stage_and_vertical_rows(): void
    {
        $stage = StageMapParser::parseXml(<<<'XML'
            <stage version="2">
                <image size="2000" height="1400" />
                <main_stage x="700" y="60" width="600" height="120" label="TARIMA" />
                <sections hasManyChildren="1">
                    <section name="VIP" section_id="VIP" locality_id="1" color="#544657" num="10" numx="5">
                        <rows>
                            <row y="3" fila="P" orientation="vertical"><seat seat_id="P1" x="3" /></row>
                            <row y="4" fila="P" orientation="vertical"><seat seat_id="P2" x="3" /></row>
                        </rows>
                    </section>
                </sections>
            </stage>
            XML);

        $this->assertSame(
            ['x' => 700, 'y' => 60, 'width' => 600, 'height' => 120, 'label' => 'TARIMA'],
            $stage['mainStage'],
        );
        $this->assertSame(['vertical', 'vertical'], array_column($stage['sections'][0]['rows'], 'orientation'));
        $this->assertSame(['x' => 5, 'y' => 10], $stage['sections'][0]['offset']);
    }

    public function test_reads_venue_objects(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><objects hasManyChildren="1">'
            .'<object kind="barra" shape="rect" x="40" y="60" width="200" height="60" rotation="15" label="BARRA" color="#8d5a2b" />'
            .'<object kind="columna" shape="ellipse" x="10" y="10" width="40" height="40" />'
            .'<object kind="otro" x="0" y="0" width="0" height="10" />'
            .'</objects><sections /></stage>'
        );

        $this->assertCount(2, $stage['objects']);
        $this->assertSame(
            ['kind' => 'barra', 'shape' => 'rect', 'x' => 40, 'y' => 60, 'width' => 200, 'height' => 60,
                'rotation' => 15.0, 'label' => 'BARRA', 'color' => '#8d5a2b'],
            $stage['objects'][0],
        );
        $this->assertSame('ellipse', $stage['objects'][1]['shape']);
        $this->assertSame([], StageMapParser::parseXml('<stage><sections /></stage>')['objects']);
    }

    public function test_reads_web_visibility(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections>'
            .'<section name="A" section_id="A" locality_id="1" capacity="10" web="true" />'
            .'<section name="B" section_id="B" locality_id="1" capacity="10" web="false" />'
            .'<section name="C" section_id="C" locality_id="1" capacity="10" />'
            .'</sections></stage>',
        );

        $this->assertSame([true, false, true], array_column($stage['sections'], 'web'));
    }

    public function test_reads_section_rotation(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections>'
            .'<section name="A" section_id="A" locality_id="1" rotation="-22.5"><rows><row y="3"><seat seat_id="A1" x="3" /></row></rows></section>'
            .'<section name="B" section_id="B" locality_id="1" capacity="10" />'
            .'</sections></stage>',
        );

        $this->assertSame([-22.5, 0.0], array_column($stage['sections'], 'rotation'));
    }

    public function test_reads_free_shape_stage_and_objects(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><main_stage x="100" y="50" width="300" height="200" label="TARIMA" points="100,50 400,50 400,120 280,120 280,250 220,250 220,120 100,120" />'
            .'<objects><object kind="barra" shape="rect" x="10" y="10" width="80" height="40" label="BARRA" color="#8d5a2b" points="10,10 90,10 50,50" />'
            .'<object kind="banos" shape="rect" x="0" y="0" width="20" height="20" points="1,2 3,4" /></objects>'
            .'<sections /></stage>',
        );

        $this->assertCount(8, $stage['mainStage']['points']);
        $this->assertSame(['x' => 280, 'y' => 250], $stage['mainStage']['points'][4]);
        $this->assertSame([['x' => 10, 'y' => 10], ['x' => 90, 'y' => 10], ['x' => 50, 'y' => 50]], $stage['objects'][0]['points']);
        // Menos de 3 puntos: se dibuja con su caja, como antes.
        $this->assertArrayNotHasKey('points', $stage['objects'][1]);
    }

    public function test_a_stage_without_text_keeps_it_empty(): void
    {
        $label = fn (string $attributes) => StageMapParser::parseXml("<stage><main_stage x=\"0\" y=\"0\" width=\"300\" height=\"100\" {$attributes} /><sections /></stage>")['mainStage']['label'];

        $this->assertSame('', $label('label=""'));
        $this->assertSame('', $label('label="  "'));
        $this->assertSame('TARIMA', $label('label="TARIMA"'));
        $this->assertSame('ESCENARIO', $label(''));
    }

    public function test_oval_and_rotated_stages_keep_their_shape(): void
    {
        $oval = StageMapParser::parseXml('<stage><main_stage x="100" y="100" width="400" height="200" shape="ellipse" label="ESCENARIO" /><sections /></stage>')['mainStage'];

        $this->assertCount(48, $oval['points']);
        $this->assertSame(['x' => 500, 'y' => 200], $oval['points'][0]);
        $this->assertSame(['x' => 300, 'y' => 300], $oval['points'][12]);
        $this->assertSame(['x' => 100, 'y' => 100, 'width' => 400, 'height' => 200], array_intersect_key($oval, array_flip(['x', 'y', 'width', 'height'])));

        $turned = StageMapParser::parseXml('<stage><main_stage x="0" y="0" width="200" height="100" shape="rect" rotation="90" /><sections /></stage>')['mainStage'];

        $this->assertSame([['x' => 150, 'y' => -50], ['x' => 150, 'y' => 150], ['x' => 50, 'y' => 150], ['x' => 50, 'y' => -50]], $turned['points']);
        $this->assertSame(['x' => 50, 'y' => -50, 'width' => 100, 'height' => 200], array_intersect_key($turned, array_flip(['x', 'y', 'width', 'height'])));

        $plain = StageMapParser::parseXml('<stage><main_stage x="0" y="0" width="200" height="100" shape="rect" /><sections /></stage>')['mainStage'];

        $this->assertArrayNotHasKey('points', $plain);
    }

    public function test_main_stage_without_size_is_ignored(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><main_stage x="10" y="10" width="0" height="50" /><sections><section name="A" section_id="A" locality_id="1" capacity="10" /></sections></stage>',
        );

        $this->assertNull($stage['mainStage']);
    }

    public function test_reads_exact_positions_of_shaped_rows_and_labels(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections><section name="FAN" section_id="FAN" locality_id="1">'
            .'<labels><label name="A" x="1" y="3" px="180.4" py="300.6" /><label name="A" x="7" y="3" /></labels>'
            .'<rows><row y="3" fila="A" orientation="horizontal" shape="v">'
            .'<seat seat_id="A1" x="3" px="210.5" py="310.25" /><seat seat_id="A2" x="4" px="abc" py="12" /><seat seat_id="A3" x="5" />'
            .'</row></rows></section></sections></stage>',
        );

        [$first, $invalid, $plain] = $stage['sections'][0]['rows'][0]['seats'];
        $this->assertSame([210.5, 310.3], [$first['px'], $first['py']]);
        $this->assertArrayNotHasKey('px', $invalid);
        $this->assertArrayNotHasKey('px', $plain);
        $this->assertSame(5, $plain['x']);

        [$exactLabel, $gridLabel] = $stage['sections'][0]['labels'];
        $this->assertSame([180.4, 300.6], [$exactLabel['px'], $exactLabel['py']]);
        $this->assertArrayNotHasKey('px', $gridLabel);
    }

    public function test_reads_the_seat_fit_of_a_section(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections>'
            .'<section name="VIP" section_id="VIP" locality_id="1" seat_scale="1.25" fit_x="-40.5" fit_y="12">'
            .'<rows><row y="3" fila="A" orientation="horizontal"><seat seat_id="A1" x="3" /></row></rows></section>'
            .'<section name="ORO" section_id="ORO" locality_id="2" seat_scale="abc" fit_x="1" fit_y="2">'
            .'<rows><row y="3" fila="A" orientation="horizontal"><seat seat_id="A1" x="3" /></row></rows></section>'
            .'</sections></stage>',
        );

        $this->assertSame(['scale' => 1.25, 'x' => -40.5, 'y' => 12.0], $stage['sections'][0]['fit']);
        $this->assertNull($stage['sections'][1]['fit']);
    }

    public function test_reads_whether_the_area_color_is_hidden(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections>'
            .'<section name="VIP" section_id="VIP" locality_id="1"><area name="VIP" color="#ff0000" hide_color="true">'
            .'<vertex x="0" y="0" /><vertex x="10" y="0" /><vertex x="10" y="10" /></area></section>'
            .'<section name="ORO" section_id="ORO" locality_id="2"><area name="ORO" color="#00ff00">'
            .'<vertex x="0" y="0" /><vertex x="10" y="0" /><vertex x="10" y="10" /></area></section>'
            .'<section name="GENERAL" section_id="GENERAL" locality_id="3" capacity="10" />'
            .'</sections></stage>',
        );

        $this->assertTrue($stage['sections'][0]['areaHidden']);
        $this->assertSame('#ff0000', $stage['sections'][0]['areaColor']);
        $this->assertFalse($stage['sections'][1]['areaHidden']);
        $this->assertFalse($stage['sections'][2]['areaHidden']);
    }

    /**
     * Con "El área sigue a los asientos" el mapeador guarda el contorno en los
     * vértices y la forma dibujada en <mapper>: el área es la de los vértices.
     */
    public function test_area_that_follows_the_seats_uses_its_vertices(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections>'
            .'<section name="VIP" section_id="VIP" locality_id="1" num="1" numx="1"><area name="VIP" color="#ff0000" outline="seats">'
            .'<vertex x="20" y="30" /><vertex x="140" y="30" /><vertex x="150" y="90" /><vertex x="10" y="90" /></area>'
            .'<rows><row y="1" fila="A"><seat seat_id="A1" x="1" px="40" py="60" /><seat seat_id="A2" x="2" px="60" py="60" /></row></rows>'
            .'</section></sections>'
            .'<mapper version="1"><msection section_id="VIP" points="0,0 200,0 200,120 0,120" radius="0" /></mapper>'
            .'</stage>',
        );

        $this->assertSame(
            [['x' => 20, 'y' => 30], ['x' => 140, 'y' => 30], ['x' => 150, 'y' => 90], ['x' => 10, 'y' => 90]],
            $stage['sections'][0]['polygon'],
        );
        $this->assertCount(2, $stage['sections'][0]['rows'][0]['seats']);
        $this->assertFalse($stage['sections'][0]['areaHidden']);
    }

    /**
     * Ícono de los asientos (mapeador): el de la sección lo llevan sus filas,
     * una fila puede tener otro o quitarlo con icon="none"; los desconocidos se ignoran.
     */
    public function test_reads_seat_icons_of_sections_and_rows(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections>'
            .'<section name="VIP" section_id="VIP" locality_id="1" icon="estrella"><rows>'
            .'<row y="1" fila="A"><seat seat_id="A1" x="1" /></row>'
            .'<row y="2" fila="B" icon="accesible"><seat seat_id="B1" x="1" /></row>'
            .'<row y="3" fila="C" icon="none"><seat seat_id="C1" x="1" /></row>'
            .'</rows></section>'
            .'<section name="ORO" section_id="ORO" locality_id="2" icon="cohete"><rows>'
            .'<row y="1" fila="A"><seat seat_id="A1" x="1" /></row>'
            .'<row y="2" fila="B" icon="CORAZON"><seat seat_id="B1" x="1" /></row>'
            .'</rows></section>'
            .'</sections></stage>',
        );

        [$vip, $oro] = $stage['sections'];
        $this->assertSame('estrella', $vip['icon']);
        $this->assertSame('estrella', $vip['rows'][0]['icon']);
        $this->assertSame('accesible', $vip['rows'][1]['icon']);
        $this->assertArrayNotHasKey('icon', $vip['rows'][2]);
        $this->assertNull($oro['icon']);
        $this->assertArrayNotHasKey('icon', $oro['rows'][0]);
        $this->assertSame('corazon', $oro['rows'][1]['icon']);
    }

    /**
     * Vista del escenario (mapeador de deboletoadmin): cada asiento lleva la foto
     * más específica — la suya (tramo), la de su fila o la de su sección.
     */
    public function test_seat_view_falls_back_to_row_then_section(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections>'
            .'<section name="VIP" section_id="VIP" locality_id="1" view="s.webp"><rows>'
            .'<row y="1" fila="A" view="r.webp"><seat seat_id="A1" x="1" view="a.webp" /><seat seat_id="A2" x="2" /></row>'
            .'<row y="2" fila="B"><seat seat_id="B1" x="1" /></row>'
            .'</rows></section>'
            .'</sections></stage>',
        );

        $section = $stage['sections'][0];
        $this->assertSame('s.webp', $section['view']);
        $this->assertSame('a.webp', $section['rows'][0]['seats'][0]['view']);
        $this->assertSame('r.webp', $section['rows'][0]['seats'][1]['view']);
        $this->assertSame('s.webp', $section['rows'][1]['seats'][0]['view']);
    }

    public function test_map_without_views_has_no_view_keys(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections>'
            .'<section name="VIP" section_id="VIP" locality_id="1"><rows>'
            .'<row y="1" fila="A"><seat seat_id="A1" x="1" /></row>'
            .'</rows></section>'
            .'</sections></stage>',
        );

        $section = $stage['sections'][0];
        $this->assertArrayNotHasKey('view', $section);
        $this->assertArrayNotHasKey('view', $section['rows'][0]['seats'][0]);
    }

    public function test_general_section_keeps_view(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections>'
            .'<section name="GENERAL" section_id="GENERAL" locality_id="1" capacity="300" view="s.webp" />'
            .'</sections></stage>',
        );

        $this->assertSame('s.webp', $stage['sections'][0]['view']);
    }

    /**
     * Filas solo para cortesías (mapeador, row@courtesy="true"): el parser las
     * marca y withoutCourtesyRows las quita con sus etiquetas y sillas de mesa;
     * una sección que se queda sin filas desaparece.
     */
    public function test_courtesy_rows_are_removed_outside_the_courtesy_panel(): void
    {
        $stage = StageMapParser::parseXml(
            '<stage><sections>'
            .'<section name="VIP" section_id="VIP" locality_id="1"><labels>'
            .'<label name="A" x="1" y="1" /><label name="B" x="1" y="2" courtesy="true" />'
            .'</labels><rows>'
            .'<row y="1" fila="A"><seat seat_id="A1" x="1" /><seat seat_id="A2" x="2" /></row>'
            .'<row y="2" fila="B" courtesy="true"><seat seat_id="B1" x="1" /></row>'
            .'<row y="3" fila="M1" table="M1" courtesy="TRUE"><seat seat_id="M1-1" x="1" /></row>'
            .'<row y="4" fila="M2" table="M2"><seat seat_id="M2-1" x="1" /></row>'
            .'</rows><tables>'
            .'<table table_id="M1" shape="round" x="1" y="3" chairs="1" sale="table" />'
            .'<table table_id="M2" shape="round" x="1" y="4" chairs="1" sale="table" />'
            .'</tables></section>'
            .'<section name="PALCO" section_id="PALCO" locality_id="2"><rows>'
            .'<row y="1" fila="P" courtesy="true"><seat seat_id="P1" x="1" /></row>'
            .'</rows></section>'
            .'<section name="GENERAL" section_id="GENERAL" locality_id="3" capacity="100" />'
            .'</sections></stage>',
        );

        $vip = $stage['sections'][0];
        $this->assertArrayNotHasKey('courtesy', $vip['rows'][0]);
        $this->assertTrue($vip['rows'][1]['courtesy']);
        $this->assertTrue($vip['rows'][2]['courtesy']);
        $this->assertTrue($vip['labels'][1]['courtesy']);
        $this->assertCount(3, $stage['sections']);

        $public = StageMapParser::withoutCourtesyRows($stage);

        $this->assertSame(['VIP', 'GENERAL'], array_column($public['sections'], 'sectionId'));
        $vip = $public['sections'][0];
        $this->assertSame(['A', 'M2'], array_column($vip['rows'], 'fila'));
        $this->assertSame(['A'], array_column($vip['labels'], 'name'));
        $this->assertSame(['M2'], array_column($vip['tables'], 'id'));
        $this->assertSame(['A1', 'A2', 'M2'], StageTables::saleUnits($vip));
        $this->assertSame($stage['sections'][2], $public['sections'][1]);
    }

    public function test_map_without_courtesy_rows_is_unchanged(): void
    {
        $stage = StageMapParser::parse(dirname(__DIR__, 2).'/PosadaConSabor.xml');

        $this->assertSame($stage, StageMapParser::withoutCourtesyRows($stage));
    }
}
