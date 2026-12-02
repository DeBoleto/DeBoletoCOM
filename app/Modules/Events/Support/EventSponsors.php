<?php

namespace App\Modules\Events\Support;

/**
 * Patrocinadores que se muestran en el boleto digital de un evento
 * (config profile.sponsors).
 */
class EventSponsors
{
    /**
     * @return list<array{name: string, image: string, url: string|null}>
     */
    public static function for(int $eventId, bool $race): array
    {
        $config = (array) config('profile.sponsors');
        $events = (array) ($config['events'] ?? []);

        if (! array_key_exists($eventId, $events) && $race && ($config['hide_on_races'] ?? false)) {
            return [];
        }

        return collect($events[$eventId] ?? $config['default'] ?? [])
            ->filter(fn ($sponsor) => is_array($sponsor) && ! empty($sponsor['image']))
            ->map(fn (array $sponsor) => [
                'name' => (string) ($sponsor['name'] ?? 'Patrocinador'),
                'image' => (string) $sponsor['image'],
                'url' => $sponsor['url'] ?? null,
            ])
            ->values()
            ->all();
    }
}
