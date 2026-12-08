<?php

namespace Tests\Feature\Checkout;

use App\Modules\BoxOffice\Services\Checkout\CheckoutState;
use App\Modules\BoxOffice\Services\Checkout\TicketLine;
use App\Modules\Checkout\Http\Requests\PayRequest;
use App\Modules\Checkout\Http\Requests\QuoteRequest;
use App\Modules\Checkout\Services\QuoteCalculator;
use App\Modules\Checkout\Services\QuoteOptions;
use App\Modules\Checkout\Support\WebCart;
use App\Modules\Events\Models\Eventos;
use App\Modules\Orders\Enums\PaymentType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class DigitalDeliveryFeeTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();
        config(['checkout.delivery_fee' => 15]);
    }

    private function quote(QuoteOptions $options): array
    {
        $cart = new WebCart(new CheckoutState(10, 20, PaymentType::Web, [new TicketLine(30, 'Preferente', 'A1', 500, 50, 20)]), false, time() + 420);

        $quote = app(QuoteCalculator::class)->quote($cart, Eventos::query()->findOrFail(10), $options);

        return [$quote->deliveryFee, $quote->total()];
    }

    public function test_the_digital_delivery_is_charged_only_when_whatsapp_is_chosen(): void
    {
        $this->assertSame([15.0, 585.0], $this->quote(new QuoteOptions));
        $this->assertSame([0.0, 570.0], $this->quote(new QuoteOptions(digitalDelivery: false)));
    }

    public function test_the_quote_request_reads_the_whatsapp_checkbox(): void
    {
        $this->assertTrue($this->optionsFor(QuoteRequest::class, ['envio_whatsapp' => true])->digitalDelivery);
        $this->assertFalse($this->optionsFor(QuoteRequest::class, ['envio_whatsapp' => false])->digitalDelivery);
        $this->assertTrue($this->optionsFor(QuoteRequest::class, [])->digitalDelivery);
    }

    public function test_the_payment_charges_the_delivery_only_with_a_whatsapp_number(): void
    {
        $this->assertTrue($this->optionsFor(PayRequest::class, ['whatsapp' => '9931112233'])->digitalDelivery);
        $this->assertFalse($this->optionsFor(PayRequest::class, ['whatsapp' => null])->digitalDelivery);
    }

    public function test_events_without_whatsapp_keep_the_delivery_charge(): void
    {
        $this->assertTrue($this->optionsFor(QuoteRequest::class, ['envio_whatsapp' => false], whatsappOffered: false)->digitalDelivery);
        $this->assertTrue($this->optionsFor(PayRequest::class, ['whatsapp' => null], whatsappOffered: false)->digitalDelivery);
    }

    /**
     * @param  class-string<QuoteRequest>  $class
     */
    private function optionsFor(string $class, array $input, bool $whatsappOffered = true): QuoteOptions
    {
        $request = $class::createFrom(Request::create('/', 'POST', $input));
        $request->setContainer($this->app)->setRedirector($this->app['redirect']);
        $request->setValidator(validator($input, ['envio_whatsapp' => ['boolean'], 'whatsapp' => ['nullable'], 'meses' => ['nullable'], 'cupon' => ['nullable']]));

        return $request->options($whatsappOffered);
    }
}
