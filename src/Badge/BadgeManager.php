<?php

namespace App\Badge;

use App\Entity\Log;
use App\Entity\User;
use App\Journal\Action;
use App\Journal\Journal;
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

/** Toutes les actions sur les badges, inscrites dans le journal même quand Weezevent les refuse. */
final readonly class BadgeManager
{
    public function __construct(
        private WeezeventClient $client,
        private WeezeventCatalog $catalog,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
        private Journal $journal,
    ) {
    }

    /**
     * @param list<BadgeData> $badges
     *
     * @throws WeezeventException
     */
    public function create(TicketAccess $ticket, array $badges, bool $notify, User $author, bool $import = false): void
    {
        $participants = array_map(
            static fn (BadgeData $badge) => self::toParticipant($ticket, $badge->withNormalizedNames(), $notify),
            $badges,
        );
        $names = array_map(static fn (NewParticipant $participant) => $participant->firstName.' '.$participant->lastName, $participants);
        [$action, $target, $details] = $import
            ? [
                Action::BadgesImported,
                1 === \count($badges) ? '1 badge' : \count($badges).' badges',
                array_map(static fn (string $name, NewParticipant $participant) => \sprintf('%s (%s)', $name, $participant->email), $names, $participants),
            ]
            : [Action::BadgeCreated, $names[0] ?? '', array_map(static fn (NewParticipant $participant) => 'Adresse : '.$participant->email, $participants)];
        if ($notify) {
            $details[] = 'Envoi par e-mail demandé';
        }

        $ids = $this->journaled($author, $action, $target, $ticket, $details, function () use ($ticket, $participants): array {
            try {
                return $this->client->addParticipants($participants);
            } finally {
                // Même en cas d'erreur : Weezevent a pu traiter la demande sans que la réponse arrive.
                $this->catalog->forgetTicket($ticket->eventId, $ticket->ticketId);
            }
        });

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
        $this->journaled($author, Action::BadgeDeleted, self::name($participant), $ticket, self::identity($participant), function () use ($ticket, $participant): void {
            try {
                $deleted = $this->client->deleteParticipant($ticket->eventId, $participant->id);
            } finally {
                $this->catalog->forgetTicket($ticket->eventId, $ticket->ticketId);
            }
            if (!$deleted) {
                throw new WeezeventException("Weezevent n'a pas supprimé ce badge.");
            }
        });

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
        $details = ['Badge n° '.$participant->id, ...self::describe($before, $update)];
        if ($notify) {
            $details[] = 'Envoi par e-mail demandé';
        }
        $this->journaled($author, Action::BadgeUpdated, self::name($participant), $ticket, $details, function () use ($ticket, $participant, $update, $notify): void {
            try {
                $this->client->updateParticipant($participant->eventId, $participant->id, $update, $notify);
            } finally {
                $this->catalog->forgetParticipants($ticket->ticketId);
            }
        });
        $this->logger->notice('Badge modifié.', ['participant' => $participant->id, 'author' => $author->getId(), 'fields' => array_keys($update->toArray()), 'notify' => $notify]);

        return true;
    }

    /** @throws WeezeventException */
    public function resend(TicketAccess $ticket, Participant $participant, User $author): void
    {
        $this->journaled($author, Action::BadgeResent, self::name($participant), $ticket, self::identity($participant), function () use ($participant): void {
            $this->client->updateParticipant($participant->eventId, $participant->id, new ParticipantUpdate(), true);
        });
        $this->logger->notice('Badge renvoyé.', ['participant' => $participant->id, 'author' => $author->getId()]);
    }

    /**
     * @return string l'adresse du PDF chez Weezevent
     *
     * @throws WeezeventException
     */
    public function download(TicketAccess $ticket, Participant $participant, User $author): string
    {
        return $this->journaled(
            $author,
            Action::BadgeDownloaded,
            self::name($participant),
            $ticket,
            self::identity($participant),
            fn (): string => $this->client->getBadgeUrl($ticket->eventId, $participant->id)
                ?? throw new WeezeventException("Weezevent n'a pas fourni ce badge en PDF."),
        );
    }

    /**
     * @template T
     *
     * @param list<string>  $details
     * @param \Closure(): T $call
     *
     * @return T
     *
     * @throws WeezeventException
     */
    private function journaled(User $author, Action $action, string $target, TicketAccess $ticket, array $details, \Closure $call): mixed
    {
        // Lu avant l'action, tant que la liste est encore en cache.
        $category = $this->categoryName($ticket);
        try {
            $result = $call();
        } catch (WeezeventException $e) {
            $this->journal->record($author, $action, $target, $category, [...$details, 'Erreur : '.$e->getMessage()], true);

            throw $e;
        }
        $this->journal->record($author, $action, $target, $category, $details);

        return $result;
    }

    private function categoryName(TicketAccess $ticket): string
    {
        try {
            $event = $this->catalog->tickets($ticket->eventId);
        } catch (WeezeventException) {
            $event = null;
        }
        $name = $event?->findTicket($ticket->ticketId)->name ?? 'Catégorie '.$ticket->ticketId;

        return null === $event ? $name : $name.' - '.$event->name;
    }

    private static function name(Participant $participant): string
    {
        return trim($participant->firstName.' '.$participant->lastName) ?: 'Sans nom';
    }

    /** @return list<string> */
    private static function identity(Participant $participant): array
    {
        return ['Badge n° '.$participant->id, ...('' === $participant->email ? [] : ['Adresse : '.$participant->email])];
    }

    /** @return list<string> */
    private static function describe(ParticipantDetails $before, ParticipantUpdate $update): array
    {
        $lines = [];
        foreach ([
            ['Adresse', $before->email, $update->email],
            ['Nom', $before->lastName, $update->lastName],
            ['Prénom', $before->firstName, $update->firstName],
            ['Société', $before->company, $update->company],
            ['Fonction', $before->position, $update->position],
        ] as [$label, $old, $new]) {
            if (null !== $new) {
                $lines[] = Journal::change($label, $old, $new);
            }
        }

        return $lines;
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
