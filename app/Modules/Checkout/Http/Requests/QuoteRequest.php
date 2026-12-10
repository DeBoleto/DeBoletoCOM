<?php

namespace App\Modules\Checkout\Http\Requests;

use App\Modules\Checkout\Services\QuoteOptions;
use App\Modules\Payments\Stripe\StripeCheckout;
use Illuminate\Foundation\Http\FormRequest;

class QuoteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meses' => ['nullable', 'integer'],
            'defender' => ['boolean'],
            'cupon' => ['nullable', 'string', 'max:40'],
            'envio_whatsapp' => ['boolean'],
            'metodo' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function options(bool $whatsappOffered = true): QuoteOptions
    {
        $installments = $this->validated('meses');

        return new QuoteOptions(
            $installments === null ? null : (int) $installments,
            $this->boolean('defender'),
            $this->validated('cupon'),
            ! $whatsappOffered || $this->sendsWhatsapp(),
            $this->input('metodo') === StripeCheckout::METHOD,
        );
    }

    protected function sendsWhatsapp(): bool
    {
        return $this->boolean('envio_whatsapp', true);
    }
}
