<?php

namespace Tests\Unit;

use App\Support\StageMapParser;
use App\Support\StageTables;
use PHPUnit\Framework\TestCase;

class StageTablesTest extends TestCase
{
    private function section(): array
    {
        return StageMapParser::parseXml(<<<'XML'
            <stage><sections><section name="Mesas" section_id="Mesas" locality_id="1">
                <rows>
                    <row y="3" fila="A"><seat seat_id="A1" x="1" /><seat seat_id="A2" x="2" /></row>
                    <row y="5" fila="M1" table="M1" labels="false"><seat seat_id="M1-1" x="1" /><seat seat_id="M1-2" x="2" /></row>
                    <row y="6" fila="M1" table="M1" labels="false"><seat seat_id="M1-3" x="1" /><seat seat_id="M1-4" x="2" /></row>
                    <row y="5" fila="M2" table="M2" labels="false"><seat seat_id="M2-1" x="5" /><seat seat_id="M2-2" x="6" /></row>
                </rows>
                <tables>
                    <table table_id="M1" shape="round" x="2" y="5" chairs="4" sale="table" />
                    <table table_id="M2" shape="rect" x="5" y="5" chairs="2" sale="seat" />
                </tables>
            </section></sections></stage>
            XML)['sections'][0];
    }

    public function test_parser_reads_the_tables_and_marks_the_chairs_of_whole_tables(): void
    {
        $section = $this->section();

        $this->assertSame(
            [
                ['id' => 'M1', 'shape' => 'round', 'chairs' => 4, 'sale' => 'table', 'seats' => ['M1-1', 'M1-2', 'M1-3', 'M1-4']],
                ['id' => 'M2', 'shape' => 'rect', 'chairs' => 2, 'sale' => 'seat', 'seats' => ['M2-1', 'M2-2']],
            ],
            $section['tables'],
        );
        $this->assertSame('M1', $section['rows'][1]['seats'][0]['table']);
        $this->assertSame('M1', $section['rows'][1]['table']);
        $this->assertArrayNotHasKey('table', $section['rows'][3]['seats'][0]);
        $this->assertArrayNotHasKey('table', $section['rows'][0]);
    }

    public function test_whole_tables_are_sold_as_one_unit_and_the_rest_by_seat(): void
    {
        $section = $this->section();

        $this->assertSame(['A1', 'A2', 'M1', 'M2-1', 'M2-2'], StageTables::saleUnits($section));
        $this->assertTrue(StageTables::isUnit($section, 'M1'));
        $this->assertFalse(StageTables::isUnit($section, 'M1-2'));
        $this->assertTrue(StageTables::isUnit($section, 'M2-2'));
        $this->assertFalse(StageTables::isUnit($section, 'M2'));
    }

    public function test_a_taken_chair_or_marker_takes_the_whole_table(): void
    {
        $section = $this->section();

        $this->assertSame(
            ['M1-3' => 'vendido', 'A1' => 'proceso', 'M1' => 'vendido', 'M1-1' => 'vendido', 'M1-2' => 'vendido', 'M1-4' => 'vendido'],
            StageTables::spreadStatuses($section, ['M1-3' => 'vendido', 'A1' => 'proceso']),
        );
        $this->assertSame(
            ['M1' => 'mio', 'M1-1' => 'mio', 'M1-2' => 'mio', 'M1-3' => 'mio', 'M1-4' => 'mio'],
            StageTables::spreadStatuses($section, ['M1' => 'mio']),
        );
        $this->assertSame(['M2-1' => 'vendido'], StageTables::spreadStatuses($section, ['M2-1' => 'vendido']));
    }
}
