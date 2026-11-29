<?php

namespace Tests\Unit;

use App\Support\StageMapParser;
use PHPUnit\Framework\TestCase;

/**
 * El XML que guarda el nuevo mapeador (resources/js/mapeador) se lee con el
 * mismo StageMapParser de la compra web.
 */
class MapeadorXmlTest extends TestCase
{
    private function stage(): array
    {
        return StageMapParser::parseXml((string) file_get_contents(dirname(__DIR__).'/Fixtures/mapeador.xml'));
    }

    public function test_every_seat_and_row_label_keeps_its_exact_position(): void
    {
        $seated = array_filter($this->stage()['sections'], fn (array $section) => $section['capacity'] === null);

        $this->assertNotEmpty($seated);
        foreach ($seated as $section) {
            $this->assertNotSame(['x' => 0, 'y' => 0], $section['offset'], "La sección {$section['name']} necesita desplazamiento para colocarse en el mapa general.");
            $this->assertNull($section['fit']);
            $this->assertSame(0.0, $section['rotation']);
            foreach ($section['rows'] as $row) {
                foreach ($row['seats'] as $seat) {
                    $this->assertArrayHasKey('px', $seat);
                    $this->assertArrayHasKey('py', $seat);
                }
            }
            foreach ($section['labels'] as $label) {
                $this->assertArrayHasKey('px', $label);
            }
        }
    }

    public function test_seat_cells_are_unique_within_each_section(): void
    {
        foreach ($this->stage()['sections'] as $section) {
            $cells = [];
            foreach ($section['rows'] as $row) {
                foreach ($row['seats'] as $seat) {
                    $cells[] = $row['y'].':'.$seat['x'];
                }
            }
            $this->assertSame(count($cells), count(array_unique($cells)), "Celdas repetidas en {$section['name']}");
        }
    }

    public function test_reads_stage_objects_and_general_sections(): void
    {
        $stage = $this->stage();

        $this->assertSame('ESCENARIO', $stage['mainStage']['label']);
        $this->assertSame('barra', $stage['objects'][0]['kind']);
        $this->assertSame('ellipse', $stage['objects'][0]['shape']);
        $this->assertSame(30.0, $stage['objects'][0]['rotation']);

        $general = array_values(array_filter($stage['sections'], fn (array $section) => $section['capacity'] !== null));
        $this->assertCount(1, $general);
        $this->assertSame(300, $general[0]['capacity']);
        $this->assertCount(4, $general[0]['polygon']);
    }
}
