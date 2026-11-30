<?php

namespace App\Modules\BoxOffice\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendPurchaseEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['correo' => trim((string) $this->input('correo'))]);
    }

    public function rules(): array
    {
        return ['correo' => ['required', 'email:rfc', 'max:150']];
    }

    public function attributes(): array
    {
        return ['correo' => 'correo electrónico'];
    }
}
