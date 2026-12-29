<?php

namespace App\Badge;

use App\Entity\Log;
use App\Entity\User;
use App\Security\TicketAccess;
use App\Service\WeezeventCatalog;
use App\Weezevent\Dto\NewParticipant;
use App\Weezevent\Dto\Participant;
use App\Weezevent\WeezeventClient;
use App\Weezevent\WeezeventException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/** Crée et supprime les badges, et en garde la trace. */
final readonly class BadgeManager
{
    public function __construct(
        private WeezeventClient $client,
        private WeezeventCatalog $catalog,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<BadgeData> $badges
     *
     * @throws WeezeventException
     */
    public function create(TicketAccess $ticket, array $badges, bool $notify, User $author): void
    {
        $ids = $this->client->addParticipants(array_map(
            static fn (BadgeData $badge) => self::toParticipant($ticket, $badge, $notify),
            $badges,
        ));
        $this->catalog->forget($ticket->eventId);

        foreach ($ids as $index => $id) {
            if (null === $id) {
                // Le badge existe : on le signale sans faire croire à un échec.
                $this->logger->error('Badge créé sans identifiant renvoyé par Weezevent : absent du journal.', ['author' => $author->getId()]);
                continue;
            }
            $this->em->persist(new Log($author, (int) $ticket->eventId, (int) $ticket->ticketId, $id, $badges[$index]->hash($ticket->eventId)));
        }
        $this->em->flush();
    }

    /** Ne renvoie le participant que s'il appartient bien à cette catégorie. */
    public function find(TicketAccess $ticket, string $participantId): ?Participant
    {
        return array_find(
            $this->client->getParticipantsByTicket($ticket->ticketId),
            static fn (Participant $participant) => $participant->id === $participantId && $participant->eventId === $ticket->eventId,
        );
    }

    /** @throws WeezeventException */
    public function delete(TicketAccess $ticket, Participant $participant, User $author): void
    {
        $deleted = $this->client->deleteParticipant($ticket->eventId, $participant->id);
        $this->catalog->forget($ticket->eventId);
        if (!$deleted) {
            throw new WeezeventException("Weezevent n'a pas supprimé ce badge.");
        }

        $log = $this->em->getRepository(Log::class)->findOneBy(['participantId' => (int) $participant->id]);
        if (null !== $log) {
            $log->markDeleted($author);
            $this->em->flush();
        }
        $this->logger->notice('Badge supprimé.', ['participant' => $participant->id, 'author' => $author->getId()]);
    }

    private static function toParticipant(TicketAccess $ticket, BadgeData $badge, bool $notify): NewParticipant
    {
        $firstName = (string) $badge->firstName;
        if (null !== $badge->nickname && '' !== $badge->nickname) {
            $firstName .= ' «'.$badge->nickname.'»';
        }

        return new NewParticipant(
            (int) $ticket->eventId,
            (int) $ticket->ticketId,
            (string) $badge->email,
            mb_strtoupper((string) $badge->lastName),
            $firstName,
            $badge->company,
            $badge->position,
            $notify,
        );
    }
}
