<?php

namespace App\Modules\Events\Support;

/**
 * Paquete "N boletos por $X" vigente para una zona.
 */
final class TicketPackage
{
    public function __construct(
        public readonly int $id,
        public readonly int $tickets,
        public readonly float $total,
    ) {}

    public function label(): string
    {
        $amount = round($this->total, 2);
        $decimals = floor($amount) == $amount ? 0 : 2;

        return $this->tickets.' por $'.number_format($amount, $decimals);
    }

    /**
     * Precio de cada boleto del paquete; el último absorbe los centavos para
     * que la suma sea exactamente el precio del paquete.
     *
     * @return list<float>
     */
    public function unitPrices(): array
    {
        $unit = floor($this->total / $this->tickets * 100) / 100;
        $prices = array_fill(0, $this->tickets, $unit);
        $prices[$this->tickets - 1] = round($this->total - $unit * ($this->tickets - 1), 2);

        return $prices;
    }

    /**
     * Cuántos de `$count` boletos entran en paquetes completos.
     */
    public function coveredTickets(int $count): int
    {
        return intdiv($count, $this->tickets) * $this->tickets;
    }

    public function toArray(): array
    {
        return ['tickets' => $this->tickets, 'total' => $this->total, 'label' => $this->label()];
    }
}
