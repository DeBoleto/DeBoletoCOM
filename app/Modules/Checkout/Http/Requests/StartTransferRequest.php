<?php

namespace App\Modules\Checkout\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartTransferRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'telefono' => $this->filled('telefono') ? preg_replace('/\D/', '', (string) $this->input('telefono')) : null,
            'correo' => $this->filled('correo') ? trim((string) $this->input('correo')) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'boletos' => ['required', 'array', 'min:1', 'max:50'],
            'boletos.*' => ['integer'],
            'telefono' => ['nullable', 'required_without:correo', 'digits:10'],
            'correo' => ['nullable', 'required_without:telefono', 'email', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'boletos.required' => 'Elige al menos un boleto.',
            'boletos.min' => 'Elige al menos un boleto.',
            'telefono.required_without' => 'Escribe el teléfono o el correo de quien recibirá los boletos.',
            'telefono.digits' => 'El teléfono debe tener 10 dígitos.',
            'correo.required_without' => 'Escribe el correo o el teléfono de quien recibirá los boletos.',
            'correo.email' => 'Escribe un correo válido.',
        ];
    }
}
