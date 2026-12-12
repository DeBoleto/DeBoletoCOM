<?php

namespace App\Modules\BoxOffice\Http\Requests;

/**
 * Confirmación de una venta de taquilla con los datos del cliente al que se
 * asigna la compra. En funciones de hoy se pueden omitir (omitir_cliente) y
 * la compra queda a nombre del vendedor.
 */
class ConfirmSaleRequest extends AssignCustomerRequest
{
    public function rules(): array
    {
        $customer = array_map(fn (array $rules) => ['exclude_if:omitir_cliente,true', ...$rules], parent::rules());

        return $customer + [
            'omitir_cliente' => ['boolean'],
            'acepto' => ['accepted'],
            'token' => ['required', 'uuid'],
        ];
    }

    public function skipsCustomer(): bool
    {
        return $this->boolean('omitir_cliente');
    }

    public function messages(): array
    {
        return ['acepto.accepted' => 'Confirma que los datos de la venta son correctos.'];
    }

    /**
     * @return array{nombre: string, apellido: string, telefono: string, correo: ?string}
     */
    public function customer(): array
    {
        return $this->safe()->only(['nombre', 'apellido', 'telefono', 'correo']);
    }
}
