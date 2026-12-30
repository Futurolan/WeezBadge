<?php

namespace App\Badge;

use App\Entity\Log;
use App\Entity\User;
use App\Security\TicketAccess;
use App\Service\WeezeventCatalog;
use App\Weezevent\Dto\NewParticipant;
use App\Weezevent\Dto\Participant;
use App\Weezevent\Dto\ParticipantDetails;
use App\Weezevent\Dto\ParticipantUpdate;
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
        try {
            $ids = $this->client->addParticipants(array_map(
                static fn (BadgeData $badge) => self::toParticipant($ticket, $badge->withNormalizedNames(), $notify),
                $badges,
            ));
        } finally {
            // Même en cas d'erreur : Weezevent a pu traiter la demande sans que la réponse arrive.
            $this->catalog->forgetTicket($ticket->eventId, $ticket->ticketId);
        }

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
            $this->catalog->participants($ticket->ticketId),
            static fn (Participant $participant) => $participant->id === $participantId && $participant->eventId === $ticket->eventId,
        );
    }

    /** @throws WeezeventException */
    public function delete(TicketAccess $ticket, Participant $participant, User $author): void
    {
        try {
            $deleted = $this->client->deleteParticipant($ticket->eventId, $participant->id);
        } finally {
            $this->catalog->forgetTicket($ticket->eventId, $ticket->ticketId);
        }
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

    /**
     * @return bool faux si rien n'a changé : Weezevent n'est alors pas appelé
     *
     * @throws WeezeventException
     */
    public function update(TicketAccess $ticket, Participant $participant, ParticipantDetails $before, BadgeData $after, bool $notify, User $author): bool
    {
        $update = self::changes($before, $after);
        if ($update->isEmpty() && !$notify) {
            return false;
        }
        try {
            $this->client->updateParticipant($participant->eventId, $participant->id, $update, $notify);
        } finally {
            $this->catalog->forgetParticipants($ticket->ticketId);
        }
        $this->logger->notice('Badge modifié.', ['participant' => $participant->id, 'author' => $author->getId(), 'fields' => array_keys($update->toArray()), 'notify' => $notify]);

        return true;
    }

    /** @throws WeezeventException */
    public function resend(Participant $participant, User $author): void
    {
        $this->client->updateParticipant($participant->eventId, $participant->id, new ParticipantUpdate(), true);
        $this->logger->notice('Badge renvoyé.', ['participant' => $participant->id, 'author' => $author->getId()]);
    }

    private static function changes(ParticipantDetails $before, BadgeData $after): ParticipantUpdate
    {
        $changed = static fn (string $old, ?string $new) => $old === (string) $new ? null : (string) $new;
        $after = $after->withNormalizedNames(BadgeData::fromParticipant($before));

        return new ParticipantUpdate(
            $changed($before->email, $after->email),
            $changed($before->lastName, $after->lastName),
            $changed($before->firstName, $after->firstNameWithNickname()),
            $changed($before->company, $after->company),
            $changed($before->position, $after->position),
        );
    }

    private static function toParticipant(TicketAccess $ticket, BadgeData $badge, bool $notify): NewParticipant
    {
        return new NewParticipant(
            (int) $ticket->eventId,
            (int) $ticket->ticketId,
            (string) $badge->email,
            (string) $badge->lastName,
            $badge->firstNameWithNickname(),
            $badge->company,
            $badge->position,
            $notify,
        );
    }
}
