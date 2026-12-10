<?php

namespace App\Modules\Checkout\Console;

use App\Modules\Checkout\Queue\VirtualQueue;
use App\Modules\Events\Models\Views\EventoVista;
use Illuminate\Console\Command;

/**
 * Enciende, apaga o consulta la fila virtual de un evento.
 */
class ManageVirtualQueue extends Command
{
    protected $signature = 'virtual-queue:set
                            {evento : pk_evento}
                            {accion : activar | desactivar | ritmo | estado}
                            {valor? : Personas por minuto al activar o con "ritmo"}';

    protected $description = 'Administra la fila virtual de un evento';

    public function handle(VirtualQueue $queue): int
    {
        $eventId = (int) $this->argument('evento');
        $value = $this->argument('valor');

        switch (strtolower((string) $this->argument('accion'))) {
            case 'activar':
            case 'enable':
            case 'ritmo':
            case 'rate':
                $event = EventoVista::query()->find($eventId);

                if ($event === null) {
                    $this->error("No existe el evento {$eventId}.");

                    return self::FAILURE;
                }

                $rate = $value !== null ? (int) $value : ($queue->settings($eventId)['rate'] ?? (int) config('checkout.virtual_queue.default_rate'));

                if ($rate < 1) {
                    $this->error('Las personas por minuto deben ser al menos 1.');

                    return self::FAILURE;
                }

                $queue->enable($eventId, (string) $event->friendly_url, (string) $event->evento, $rate);
                $this->info("Fila virtual encendida para {$event->evento} ({$eventId}): {$rate} personas por minuto.");

                return self::SUCCESS;

            case 'desactivar':
            case 'disable':
                $queue->disable($eventId);
                $this->info("Fila virtual apagada para el evento {$eventId}.");

                return self::SUCCESS;

            case 'estado':
            case 'status':
                $settings = $queue->settings($eventId);
                $counts = $queue->counts($eventId);

                $this->table(['', ''], [
                    ['Evento', $eventId],
                    ['Fila', $settings === null ? 'Apagada' : 'Encendida'],
                    ['Personas por minuto', $settings['rate'] ?? '—'],
                    ['En espera', $counts['waiting']],
                    ['Con pase', $counts['active']],
                ]);

                return self::SUCCESS;
        }

        $this->error('Acción no válida. Usa: activar, desactivar, ritmo o estado.');

        return self::FAILURE;
    }
}
