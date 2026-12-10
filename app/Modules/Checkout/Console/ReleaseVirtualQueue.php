<?php

namespace App\Modules\Checkout\Console;

use App\Modules\Checkout\Queue\VirtualQueue;
use Illuminate\Console\Command;

/**
 * Corre cada 10 segundos: entrega pases a la siguiente parte de cada fila
 * virtual encendida (personas por minuto ÷ 6) y saca a quien dejó de esperar.
 */
class ReleaseVirtualQueue extends Command
{
    protected $signature = 'virtual-queue:release';

    protected $description = 'Deja pasar a la siguiente parte de las filas virtuales encendidas';

    public function handle(VirtualQueue $queue): int
    {
        foreach ($queue->enabledEvents() as $eventId) {
            $settings = $queue->settings($eventId);

            if ($settings === null) {
                continue;
            }

            $result = $queue->release($eventId, (int) ceil($settings['rate'] / 6));

            if ($result['released'] > 0 || $result['dropped'] > 0) {
                $this->info("Evento {$eventId}: {$result['released']} con pase, {$result['dropped']} dejaron la fila.");
            }
        }

        return self::SUCCESS;
    }
}
