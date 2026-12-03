<?php

namespace Tests\Feature\Checkout;

use App\Modules\BoxOffice\Services\Checkout\CheckoutState;
use App\Modules\BoxOffice\Services\Checkout\TicketLine;
use App\Modules\BoxOffice\Services\Checkout\TicketPricing;
use App\Modules\Events\Models\EventosLocalidades;
use App\Modules\Events\Models\Views\EventoVista;
use App\Modules\Events\Support\EventPromotions;
use App\Modules\Orders\Enums\PaymentType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyCheckoutSchema;
use Tests\TestCase;

class TicketPackagePricingTest extends TestCase
{
    use LegacyCheckoutSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacyCheckoutTables();
        $this->seedSeatMapEvent();
    }

    public function test_two_tickets_cost_the_package_price_and_the_third_is_regular(): void
    {
        $this->package(2, 800);

        $this->assertSame([400.0, 400.0], $this->prices(['A1', 'A2']));
        $this->assertSame([400.0, 400.0, 500.0], $this->prices(['A1', 'A2', 'A3']));
        $this->assertSame([400.0, 400.0, 400.0, 400.0], $this->prices(['A1', 'A2', 'A3', 'A4']));
        $this->assertSame([500.0], $this->prices(['A1']));

        $priced = $this->seatMap(['A1', 'A2', 'A3']);
        $this->assertSame('2 por $800', $priced->promotionText);
        $this->assertSame(['2 por $800', '2 por $800', null], array_map(fn (TicketLine $line) => $line->package, $priced->lines));
    }

    public function test_cents_go_to_the_last_ticket_of_each_package(): void
    {
        $this->package(3, 1000);

        $this->assertSame([333.33, 333.33, 333.34], $this->prices(['A1', 'A2', 'A3']));
    }

    public function test_the_package_does_not_mix_with_other_promotions_or_discounts(): void
    {
        $this->package(2, 800);

        $this->assertSame([450.0, 450.0], $this->prices(['A1', 'A2'], discount: 10));

        DB::table('eventos_localidades')->update(['promocion' => 1]);
        $priced = $this->seatMap(['A1', 'A2']);
        $this->assertSame([500.0, 0.0], array_map(fn (TicketLine $line) => $line->price, $priced->lines));
        $this->assertSame('2X1', $priced->promotionText);

        DB::table('eventos_localidades')->update(['promocion' => 0, 'promocion_porcentaje' => 10]);
        $this->assertSame([450.0, 450.0], $this->prices(['A1', 'A2']));

        DB::table('eventos_localidades')->update(['promocion_porcentaje' => 0]);
        DB::table('eventos')->update(['promocion_porcentaje' => 20]);
        $this->assertSame([400.0, 400.0], $this->prices(['A1', 'A2']));
        $this->assertSame('', $this->seatMap(['A1', 'A2'])->promotionText);
    }

    public function test_channel_dates_zone_and_price_rules(): void
    {
        $this->package(2, 800, ['canal' => 2]);
        $this->assertSame([500.0, 500.0], $this->prices(['A1', 'A2']));
        $this->assertSame([400.0, 400.0], $this->prices(['A1', 'A2'], PaymentType::Cash));

        DB::table('eventos_localidades_paquetes')->update(['canal' => 1, 'fecha_fin' => now()->subDay()]);
        $this->assertSame([500.0, 500.0], $this->prices(['A1', 'A2']));

        DB::table('eventos_localidades_paquetes')->update(['fecha_fin' => null, 'eliminado' => 1]);
        $this->assertSame([500.0, 500.0], $this->prices(['A1', 'A2']));

        DB::table('eventos_localidades_paquetes')->delete();
        $this->package(2, 1000, ['pk_evento_localidad' => null]);
        $this->assertSame([500.0, 500.0], $this->prices(['A1', 'A2']), 'Un paquete que no es más barato no aplica.');

        $this->package(2, 900, ['pk_evento_localidad' => null]);
        DB::table('eventos_localidades_paquetes')->where('precio_total', 1000)->delete();
        $this->assertSame([450.0, 450.0], $this->prices(['A1', 'A2']));

        $this->package(3, 1200);
        $this->assertSame([400.0, 400.0, 400.0], $this->prices(['A1', 'A2', 'A3']), 'El paquete de la zona reemplaza al del evento.');
    }

    public function test_fees_are_charged_over_the_package_price_like_a_discount(): void
    {
        $this->package(2, 800);
        $packaged = $this->seatMap(['A1', 'A2'])->lines[0];

        DB::table('eventos_localidades_paquetes')->delete();
        DB::table('eventos_localidades')->update(['promocion_porcentaje' => 20]);
        $discounted = $this->seatMap(['A1'])->lines[0];

        $this->assertSame(400.0, $discounted->price);
        $this->assertSame($discounted->serviceFee, $packaged->serviceFee);
        $this->assertSame($discounted->paymentFee, $packaged->paymentFee);
    }

    public function test_special_tickets_keep_their_price_and_do_not_count_for_the_package(): void
    {
        $this->package(2, 800);
        $special = DB::table('eventos_localidades_especiales')->insertGetId([
            'pk_evento_localidad' => 30, 'evento_localidad' => 'Niño', 'precio' => 300,
        ]);

        $priced = app(TicketPricing::class)->forSeatMap(
            $this->event(), $this->locality(), PaymentType::Web, ['A1', 'A2', 'A3'], false, null, ['A1' => $special],
        );

        $this->assertSame([300.0, 400.0, 400.0], array_map(fn (TicketLine $line) => $line->price, $priced->lines));
        $this->assertSame([null, '2 por $800', '2 por $800'], array_map(fn (TicketLine $line) => $line->package, $priced->lines));
    }

    public function test_quantity_sales_use_the_package_too(): void
    {
        $this->package(2, 800);

        $priced = app(TicketPricing::class)->forQuantities(
            $this->event(), EventosLocalidades::query()->get(), PaymentType::Web, [30 => 3], false, null,
        );

        $this->assertSame([400.0, 400.0, 500.0], array_map(fn (TicketLine $line) => $line->price, $priced->lines));
        $this->assertSame('2 por $800', $priced->promotionText);
    }

    public function test_the_promotion_notice_only_shows_when_a_package_is_complete(): void
    {
        $this->package(2, 800);

        $state = fn (array $seats) => CheckoutState::fromArray((new CheckoutState(10, 20, PaymentType::Web, $this->seatMap($seats)->lines, promotionText: $this->seatMap($seats)->promotionText))->toArray());

        $this->assertSame('', $state(['A1'])->appliedPromotionText());
        $this->assertSame('2 por $800', $state(['A1', 'A2', 'A3'])->appliedPromotionText());
        $this->assertSame(2, $state(['A1', 'A2', 'A3'])->packagedCount());
    }

    public function test_zone_labels_show_the_package_for_each_channel(): void
    {
        $this->package(2, 800, ['canal' => 1]);

        $this->assertSame(['label' => '2 por $800', 'own' => true], app(EventPromotions::class)->forEvent(10)['zones'][30]);
        $this->assertSame([], app(EventPromotions::class)->forEvent(10, PaymentType::Cash)['zones']);

        DB::table('eventos_localidades_paquetes')->update(['pk_evento_localidad' => null, 'canal' => 3]);
        $promotions = app(EventPromotions::class)->forEvent(10, PaymentType::Cash);
        $this->assertSame('2 por $800', $promotions['general']);
        $this->assertSame(['label' => '2 por $800', 'scope' => 'general'], $promotions['badge']);

        DB::table('eventos_localidades')->update(['promocion' => 1]);
        $this->assertSame('2x1', app(EventPromotions::class)->forEvent(10)['zones'][30]['label']);
    }

    public function test_without_the_table_prices_stay_normal(): void
    {
        DB::statement('DROP TABLE eventos_localidades_paquetes');

        $this->assertSame([500.0, 500.0], $this->prices(['A1', 'A2']));
    }

    private function package(int $tickets, float $total, array $attributes = []): void
    {
        DB::table('eventos_localidades_paquetes')->insert($attributes + [
            'pk_evento' => 10, 'pk_evento_localidad' => 30, 'boletos' => $tickets, 'precio_total' => $total, 'canal' => 3, 'eliminado' => 0,
        ]);
    }

    private function seatMap(array $seats, PaymentType $type = PaymentType::Web, ?int $discount = null)
    {
        return app(TicketPricing::class)->forSeatMap($this->event(), $this->locality(), $type, $seats, false, $discount);
    }

    private function prices(array $seats, PaymentType $type = PaymentType::Web, ?int $discount = null): array
    {
        return array_map(fn (TicketLine $line) => $line->price, $this->seatMap($seats, $type, $discount)->lines);
    }

    private function event(): EventoVista
    {
        return EventoVista::query()->findOrFail(10);
    }

    private function locality(): EventosLocalidades
    {
        return EventosLocalidades::query()->findOrFail(30);
    }
}
