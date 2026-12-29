<?php

namespace App\Service;

use App\Security\TicketAccess;
use App\Security\TicketVoter;
use App\Weezevent\Dto\Event;
use App\Weezevent\Dto\Ticket;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/** L'événement et la catégorie choisis par les admins pour toute l'application. */
final readonly class CurrentEvent
{
    public function __construct(
        private ParameterService $parameters,
        private WeezeventCatalog $catalog,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    public function eventId(): ?string
    {
        return $this->read('eventID');
    }

    public function categoryId(): ?string
    {
        return $this->read('categoryID');
    }

    public function choose(string $eventId, string $categoryId): void
    {
        $this->parameters->set(ParameterService::DEFAULT_CATEGORY, ['eventID' => $eventId, 'categoryID' => $categoryId]);
    }

    public function event(): ?Event
    {
        $eventId = $this->eventId();

        return null === $eventId ? null : $this->catalog->event($eventId);
    }

    /** @return list<Ticket> */
    public function tickets(): array
    {
        $eventId = $this->eventId();
        $categoryId = $this->categoryId();
        if (null === $eventId || null === $categoryId) {
            return [];
        }

        return $this->catalog->tickets($eventId)?->findCategory($categoryId)->tickets ?? [];
    }

    /** @return list<Ticket> les catégories de badges accessibles à l'utilisateur connecté */
    public function allowedTickets(): array
    {
        $eventId = (string) $this->eventId();

        return array_values(array_filter(
            $this->tickets(),
            fn (Ticket $ticket) => $this->authorization->isGranted(TicketVoter::MANAGE, new TicketAccess($eventId, $ticket->id)),
        ));
    }

    /** Un badge peut-il être créé ici ? Seule la catégorie par défaut est proposée dans le formulaire. */
    public function canCreateIn(string $eventId, string $ticketId): bool
    {
        return $eventId === $this->eventId()
            && array_any($this->allowedTickets(), static fn (Ticket $ticket) => $ticket->id === $ticketId);
    }

    private function read(string $key): ?string
    {
        $value = $this->parameters->get(ParameterService::DEFAULT_CATEGORY)[$key] ?? null;

        return \is_scalar($value) && '' !== (string) $value ? (string) $value : null;
    }
}
