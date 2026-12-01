<?php

namespace App\Modules\BoxOffice\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos del cliente de una venta de taquilla: solo el teléfono es obligatorio.
 * Sin nombre o apellido se guarda "." y sin correo queda vacío.
 */
class AssignCustomerRequest extends FormRequest
{
    public const BLANK_NAME = '.';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = mb_strtolower(trim((string) $this->input('correo')));

        $this->merge([
            'nombre' => $this->nameOrBlank('nombre'),
            'apellido' => $this->nameOrBlank('apellido'),
            'telefono' => preg_replace('/\D+/', '', (string) $this->input('telefono')),
            'correo' => $email === '' ? null : $email,
        ]);
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:100'],
            'apellido' => ['required', 'string', 'max:100'],
            'telefono' => ['required', 'digits:10'],
            'correo' => ['nullable', 'email:rfc', 'max:150'],
        ];
    }

    public function attributes(): array
    {
        return ['telefono' => 'teléfono'];
    }

    private function nameOrBlank(string $key): string
    {
        $value = trim((string) $this->input($key));

        return $value === '' ? self::BLANK_NAME : $value;
    }
}
