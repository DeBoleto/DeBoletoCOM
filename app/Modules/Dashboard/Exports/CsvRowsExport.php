<?php

namespace App\Modules\Dashboard\Exports;

use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;

/**
 * Exportación CSV con BOM (para que Excel lea los acentos), separada por
 * comas, como los CSV de deboletox.
 */
class CsvRowsExport extends RowsExport implements WithCustomCsvSettings
{
    public function getCsvSettings(): array
    {
        return ['delimiter' => ',', 'enclosure' => '"', 'line_ending' => PHP_EOL, 'use_bom' => true];
    }
}
