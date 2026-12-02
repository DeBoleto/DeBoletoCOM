<?php

namespace App\Modules\Orders\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RefundRequestForm extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $files = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:'.config('refunds.max_upload_kb')];

        return [
            'titular' => ['required', 'string', 'min:5', 'max:120', "regex:/^[\\pL\\s.'-]+$/u"],
            'banco' => ['required', 'integer', Rule::in(array_keys(config('refunds.banks')))],
            'otro_banco' => ['nullable', Rule::requiredIf(fn () => (int) $this->input('banco') === (int) config('refunds.other_bank')), 'string', 'max:100'],
            'tarjeta' => ['bail', 'required', 'digits:16', $this->luhn()],
            'cuenta' => ['nullable', 'digits_between:10,11'],
            'correo' => ['required', 'email', 'max:100'],
            'telefono' => ['required', 'digits:10'],
            'ine' => ['required', ...$files],
            'boletos' => ['nullable', ...$files],
            'acepto' => ['accepted'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $digits = fn (string $key) => preg_replace('/\D+/', '', (string) $this->input($key));

        $this->merge([
            'titular' => preg_replace('/\s+/', ' ', trim((string) $this->input('titular'))),
            'tarjeta' => $digits('tarjeta'),
            'cuenta' => $digits('cuenta') ?: null,
            'telefono' => $digits('telefono'),
            'correo' => trim((string) $this->input('correo')),
        ]);
    }

    public function messages(): array
    {
        return [
            'titular.required' => 'Escribe el nombre del titular de la tarjeta.',
            'titular.min' => 'Escribe el nombre completo del titular.',
            'titular.regex' => 'El nombre del titular solo puede tener letras y espacios.',
            'banco.required' => 'Elige el banco de la tarjeta.',
            'banco.in' => 'Elige un banco de la lista.',
            'otro_banco.required' => 'Escribe el nombre de tu banco.',
            'tarjeta.required' => 'Escribe los 16 dígitos de tu tarjeta de débito.',
            'tarjeta.digits' => 'La tarjeta debe tener 16 dígitos.',
            'cuenta.digits_between' => 'El número de cuenta debe tener 10 u 11 dígitos.',
            'correo.required' => 'Escribe tu correo para avisarte del reembolso.',
            'correo.email' => 'Escribe un correo válido.',
            'telefono.required' => 'Escribe tu teléfono a 10 dígitos.',
            'telefono.digits' => 'El teléfono debe tener 10 dígitos.',
            'ine.required' => 'Sube tu identificación oficial (INE).',
            'ine.mimes' => 'La identificación debe ser PDF, JPG o PNG.',
            'ine.max' => 'La identificación pesa más de 10 MB.',
            'boletos.mimes' => 'Los boletos deben ser PDF, JPG o PNG.',
            'boletos.max' => 'El archivo de los boletos pesa más de 10 MB.',
            'acepto.accepted' => 'Confirma que los datos son correctos.',
        ];
    }

    private function luhn(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $sum = 0;
            foreach (array_reverse(str_split((string) $value)) as $index => $digit) {
                $digit = (int) $digit * ($index % 2 ? 2 : 1);
                $sum += $digit > 9 ? $digit - 9 : $digit;
            }

            if ($sum % 10 !== 0) {
                $fail('El número de tarjeta no es válido. Revisa los 16 dígitos.');
            }
        };
    }
}
