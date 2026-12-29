<?php

namespace App\Controller;

use App\Security\TicketAccess;
use App\Security\TicketVoter;
use App\Service\CurrentEvent;
use App\Service\Teams;
use App\Service\WeezeventCatalog;
use App\Weezevent\WeezeventClient;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class EventsController extends AppController
{
    public function __construct(private readonly WeezeventCatalog $catalog)
    {
    }

    #[Route('/events', name: 'eventsListPage', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function events(): Response
    {
        return $this->render('events/events.html.twig', ['events' => $this->catalog->events()]);
    }

    #[Route('/event/{eventID}', name: 'eventTicketsListPage', requirements: ['eventID' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function categories(string $eventID, CurrentEvent $currentEvent): Response
    {
        return $this->render('events/eventTickets.html.twig', [
            'event' => $this->catalog->tickets($eventID) ?? throw $this->createNotFoundException(),
            'defaultEventId' => $currentEvent->eventId(),
            'defaultCategoryId' => $currentEvent->categoryId(),
        ]);
    }

    #[Route('/event/{eventID}/ticket/{ticketID}', name: 'eventParticipantsByTicketPage', requirements: ['eventID' => Requirement::DIGITS, 'ticketID' => Requirement::DIGITS], methods: ['GET'])]
    public function participants(string $eventID, string $ticketID, WeezeventClient $client, CurrentEvent $currentEvent): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::MANAGE, new TicketAccess($eventID, $ticketID));

        // Le ticket doit exister dans CET événement, sinon l'adresse a été modifiée à la main.
        $ticket = $this->catalog->tickets($eventID)?->findTicket($ticketID) ?? throw $this->createNotFoundException();
        $participants = $client->getParticipantsByTicket($ticketID);

        return $this->render('events/eventParticipants.html.twig', [
            'eventId' => $eventID,
            'ticket' => $ticket,
            'canCreate' => $currentEvent->canCreateIn($eventID, $ticketID),
            'count' => \count($participants),
            'teams' => $ticket->isTeam() ? Teams::group($participants) : null,
            'participants' => $participants,
        ]);
    }
}
