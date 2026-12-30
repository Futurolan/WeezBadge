<?php

namespace App\Service;

use App\Weezevent\Dto\Event;
use App\Weezevent\Dto\EventTickets;
use App\Weezevent\Dto\Participant;
use App\Weezevent\WeezeventClient;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Lectures Weezevent gardées en cache et partagées entre tous les utilisateurs.
 *
 * Chaque liste est rangée sous un numéro de version tiré au hasard. La vider
 * revient à oublier ce numéro : une lecture commencée avant une modification
 * se range alors sous l'ancien, que plus personne ne consulte.
 */
final readonly class WeezeventCatalog
{
    /** Tout ce qui contient des badges ou leur nombre. */
    private const int TTL = 120;
    /** Noms et dates des événements. */
    private const int EVENT_TTL = 3600;
    private const int VERSION_TTL = 86400;

    public function __construct(private WeezeventClient $client, private CacheInterface $cache)
    {
    }

    /** @return list<Event> les événements ouverts, avec leur nombre de participants */
    public function events(): array
    {
        return $this->read('events.open', self::TTL, fn () => $this->client->getEvents(false));
    }

    /** Pour son nom et ses dates : le nombre de participants peut dater d'une heure. */
    public function event(string $eventId): ?Event
    {
        $events = $this->read('events.all', self::EVENT_TTL, fn () => $this->client->getEvents(true));

        return array_find($events, static fn (Event $event) => $event->id === $eventId);
    }

    public function tickets(string $eventId): ?EventTickets
    {
        return $this->read('tickets.'.$eventId, self::TTL, fn () => $this->client->getEventTickets($eventId));
    }

    /** @return list<Participant> */
    public function participants(string $ticketId): array
    {
        return $this->read('participants.'.$ticketId, self::TTL, fn () => $this->client->getParticipantsByTicket($ticketId));
    }

    /** À appeler après la modification d'un badge. */
    public function forgetParticipants(string $ticketId): void
    {
        $this->forget('participants.'.$ticketId);
    }

    /** À appeler après une création ou une suppression : les compteurs changent aussi. */
    public function forgetTicket(string $eventId, string $ticketId): void
    {
        $this->forgetParticipants($ticketId);
        $this->forget('tickets.'.$eventId);
        $this->forget('events.open');
    }

    public function forgetEvents(?string $eventId = null): void
    {
        $this->forget('events.open');
        $this->forget('events.all');
        if (null !== $eventId) {
            $this->forget('tickets.'.$eventId);
        }
    }

    /**
     * Une erreur de Weezevent ou une réponse vide (null) n'est jamais gardée.
     *
     * @template T
     *
     * @param \Closure(): T $load
     *
     * @return T
     */
    private function read(string $name, int $ttl, \Closure $load): mixed
    {
        // La version est lue AVANT les données : c'est ce qui rend l'oubli fiable.
        $version = $this->cache->get(self::versionKey($name), static function (ItemInterface $item): string {
            $item->expiresAfter(self::VERSION_TTL);

            return bin2hex(random_bytes(8));
        });

        return $this->cache->get('weezevent.data.'.hash('xxh128', $name).'.'.$version, static function (ItemInterface $item, bool &$save) use ($ttl, $load): mixed {
            $item->expiresAfter($ttl);
            $value = $load();
            $save = null !== $value;

            return $value;
        });
    }

    private function forget(string $name): void
    {
        $this->cache->delete(self::versionKey($name));
    }

    private static function versionKey(string $name): string
    {
        return 'weezevent.version.'.hash('xxh128', $name);
    }
}
