<?php

namespace App\Service;

use App\Weezevent\Dto\Event;
use App\Weezevent\Dto\EventTickets;
use App\Weezevent\WeezeventClient;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** Événements et catégories, gardés une minute : chaque page les affiche dans le menu. */
final readonly class WeezeventCatalog
{
    private const int TTL = 60;

    public function __construct(private WeezeventClient $client, private CacheInterface $cache)
    {
    }

    /** @return list<Event> */
    public function events(bool $includeClosed = false): array
    {
        return $this->cache->get('weezevent.events.'.($includeClosed ? 'all' : 'open'), function (ItemInterface $item) use ($includeClosed) {
            $item->expiresAfter(self::TTL);

            return $this->client->getEvents($includeClosed);
        });
    }

    public function event(string $eventId): ?Event
    {
        return array_find($this->events(true), static fn (Event $event) => $event->id === $eventId);
    }

    public function tickets(string $eventId): ?EventTickets
    {
        return $this->cache->get(self::ticketsKey($eventId), function (ItemInterface $item) use ($eventId) {
            $item->expiresAfter(self::TTL);

            return $this->client->getEventTickets($eventId);
        });
    }

    /** À appeler après une création ou une suppression, pour que les compteurs soient justes. */
    public function forget(string $eventId): void
    {
        $this->cache->delete(self::ticketsKey($eventId));
        $this->cache->delete('weezevent.events.all');
        $this->cache->delete('weezevent.events.open');
    }

    private static function ticketsKey(string $eventId): string
    {
        return 'weezevent.tickets.'.hash('xxh128', $eventId);
    }
}
