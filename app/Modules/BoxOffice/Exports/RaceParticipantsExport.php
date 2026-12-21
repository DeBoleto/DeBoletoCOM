<?php

namespace App\Modules\BoxOffice\Exports;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Registro de participantes de una carrera, incluidos los boletos sin registrar.
 *
 * Si el evento tiene respuestas del cuestionario de registro (evento_boleto_carrera_respuestas,
 * las guardan la compra en línea y la taquilla), lleva una columna por pregunta con lo que
 * respondió cada corredor. A quien no tenga ninguna respuesta (registro anterior al cuestionario)
 * se le llena cada pregunta como antes: talla, género y tipo de sangre con los catálogos de
 * boxoffice.rules y el resto con su columna fija (nombre, correo, teléfono…), así no hay una
 * segunda columna con el mismo dato. Si esos datos anteriores no tienen pregunta equivalente en
 * el cuestionario, se agregan sus columnas al final. Sin respuestas se arma como antes.
 */
class RaceParticipantsExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles
{
    private readonly array $catalog;

    private ?array $legacyExtras = null;

    /**
     * @param  list<array{id: int, label: string, column: string|null}>  $questions
     * @param  array<int, array<int, string>>  $answers  [pk_evento_boleto_carrera => [pregunta => respuesta]]
     */
    public function __construct(
        private readonly int $eventId,
        private readonly Collection $registered,
        private readonly Collection $pending,
        private readonly array $questions = [],
        private readonly array $answers = [],
    ) {
        $rules = config('boxoffice.rules.race_registration');
        $this->catalog = ($rules['events'][$eventId] ?? []) + $rules['default'];
    }

    public function headings(): array
    {
        return array_keys($this->row(null));
    }

    public function array(): array
    {
        $rows = $this->registered->map(fn ($participant) => $this->row($participant))->all();

        foreach ($this->pending as $ticket) {
            $rows[] = array_merge(array_fill_keys($this->headings(), ''), [
                'Folio' => $ticket->pk_evento_funcion_boleto,
                'Categoría' => $ticket->evento_localidad,
            ]);
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    private function row(?object $p): array
    {
        if ($this->questions !== [] && $this->answers !== []) {
            return $this->questionnaireRow($p);
        }

        $row = [
            'Folio' => $p?->pk_evento_funcion_boleto,
            'Categoría' => $p?->evento_localidad,
        ];

        if (isset($this->catalog['extra']) && ($this->catalog['extra_first'] ?? isset($this->catalog['extra_fixed_outside']))) {
            $row[$this->catalog['extra']['label']] = $p ? $this->extra($p) : null;
        }

        $row += [
            'No. participante' => $p?->num_participante,
            'Nombre' => $p?->nombre,
            'Correo' => $p?->correo,
            'Teléfono' => $p?->telefono,
            'Fecha de registro' => $p?->creacion_fecha,
            'Fecha de nacimiento' => $p?->fecha_nacimiento,
            'Edad' => $p && $p->fecha_nacimiento ? Carbon::parse($p->fecha_nacimiento)->age : null,
            'Talla' => $p ? $this->pick('sizes', $p->talla) : null,
        ];

        if (! ($this->catalog['partner'] ?? false)) {
            $row['Género'] = $p ? $this->pick('genders', $p->genero) : null;
            $row['Tipo de sangre'] = $p ? $this->pick('blood', $p->tipo_sangre) : null;
        }

        $row[($this->catalog['partner'] ?? false) ? 'Nombre de pareja' : 'Contacto de emergencia'] = $p?->nombre_emergencia;
        $row['Teléfono de emergencia'] = $p?->telefono_emergencia;
        $row['Discapacidad'] = $p?->discapacidad;

        if (isset($this->catalog['extra']) && ! isset($this->catalog['extra_fixed_outside'])) {
            $row[$this->catalog['extra']['label']] = $p ? $this->extra($p) : null;
        }

        if (isset($this->catalog['extra_b'])) {
            $row[$this->catalog['extra_b']] = $p?->tipo_extrab;
        }

        return $row;
    }

    /**
     * Datos de antes del cuestionario que tienen catálogo: [campo, catálogo, encabezado, palabras
     * con las que se reconoce la pregunta equivalente].
     */
    private const LEGACY_FIELDS = [
        ['talla', 'sizes', 'Talla', ['talla']],
        ['genero', 'genders', 'Género', ['genero', 'sexo']],
        ['tipo_sangre', 'blood', 'Tipo de sangre', ['sangre']],
    ];

    /**
     * Campo anterior (de LEGACY_FIELDS) que corresponde a una pregunta, o null.
     */
    private function legacyField(string $label): ?array
    {
        $text = Str::lower(Str::ascii($label));

        foreach (self::LEGACY_FIELDS as $field) {
            foreach ($field[3] as $word) {
                if (str_contains($text, $word)) {
                    return $field;
                }
            }
        }

        return null;
    }

    /**
     * Lo que un registro anterior al cuestionario guarda para una pregunta.
     */
    private function legacyAnswer(array $question, object $p): mixed
    {
        $field = $this->legacyField($question['label']);

        if ($field !== null) {
            return $this->pick($field[1], $p->{$field[0]} ?? null);
        }

        return $question['column'] !== null ? ($p->{$question['column']} ?? null) : null;
    }

    /**
     * Campos anteriores con dato en algún registro sin respuestas y sin pregunta equivalente.
     */
    private function legacyExtraFields(): array
    {
        $covered = array_filter(array_map(fn (array $question) => $this->legacyField($question['label'])[0] ?? null, $this->questions));
        $legacy = $this->registered->filter(fn ($p) => ($this->answers[(int) ($p->pk_evento_boleto_carrera ?? 0)] ?? []) === []);

        return array_values(array_filter(
            self::LEGACY_FIELDS,
            fn (array $field) => ! in_array($field[0], $covered, true)
                && $legacy->contains(fn ($p) => ! in_array($this->pick($field[1], $p->{$field[0]} ?? null), [null, ''], true)),
        ));
    }

    /**
     * Fila con una columna por pregunta del cuestionario de registro.
     */
    private function questionnaireRow(?object $p): array
    {
        $row = [
            'Folio' => $p?->pk_evento_funcion_boleto,
            'Categoría' => $p?->evento_localidad,
            'No. participante' => $p?->num_participante,
            'Fecha de registro' => $p?->creacion_fecha,
        ];
        $answers = $p ? ($this->answers[(int) ($p->pk_evento_boleto_carrera ?? 0)] ?? []) : [];

        foreach ($this->questions as $question) {
            $label = $question['label'];

            for ($n = 2; array_key_exists($label, $row); $n++) {
                $label = "{$question['label']} ({$n})";
            }

            $value = $p !== null && $answers === []
                ? $this->legacyAnswer($question, $p)
                : ($answers[$question['id']] ?? null);

            $row[$label] = $value;

            if ($question['column'] === 'fecha_nacimiento') {
                $row['Edad'] = $value ? rescue(fn () => Carbon::parse($value)->age, null, false) : null;
            }
        }

        foreach ($this->legacyExtras ??= $this->legacyExtraFields() as $field) {
            $row[$field[2]] = $p !== null && $answers === [] ? $this->pick($field[1], $p->{$field[0]} ?? null) : null;
        }

        return $row;
    }

    private function extra(object $participant): ?string
    {
        $option = max(1, (int) $participant->tipo_extra);
        $fixed = $this->catalog['extra_fixed_outside'] ?? null;

        if ($fixed && ! in_array((int) $participant->pk_evento_localidad, $fixed['localities'], true)) {
            $option = $fixed['option'];
        }

        return $this->catalog['extra']['options'][$option - 1] ?? null;
    }

    private function pick(string $list, mixed $value): ?string
    {
        $index = (int) $value - 1;

        return $index >= 0 ? ($this->catalog[$list][$index] ?? null) : null;
    }
}
