<?php

namespace App\Controller;

use App\Security\TicketAccess;
use App\Security\TicketVoter;
use App\Service\CurrentEvent;
use App\Service\Teams;
use App\Service\WeezeventCatalog;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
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

    /** Relit Weezevent sans attendre, par exemple après un changement fait directement chez lui. */
    #[Route('/events/refresh/{eventID}', name: 'refreshEvents', requirements: ['eventID' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    #[IsCsrfTokenValid('refresh')]
    public function refreshEvents(?string $eventID = null): Response
    {
        $this->catalog->forgetEvents($eventID);

        return null === $eventID
            ? $this->redirectToRoute('eventsListPage')
            : $this->redirectToRoute('eventTicketsListPage', ['eventID' => $eventID]);
    }

    #[Route('/event/{eventID}/ticket/{ticketID}/refresh', name: 'refreshTicket', requirements: ['eventID' => Requirement::DIGITS, 'ticketID' => Requirement::DIGITS], methods: ['POST'])]
    #[IsCsrfTokenValid('refresh')]
    public function refreshTicket(string $eventID, string $ticketID): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::MANAGE, new TicketAccess($eventID, $ticketID));
        $this->catalog->forgetTicket($eventID, $ticketID);

        return $this->redirectToRoute('eventParticipantsByTicketPage', ['eventID' => $eventID, 'ticketID' => $ticketID]);
    }

    #[Route('/event/{eventID}/ticket/{ticketID}', name: 'eventParticipantsByTicketPage', requirements: ['eventID' => Requirement::DIGITS, 'ticketID' => Requirement::DIGITS], methods: ['GET'])]
    public function participants(string $eventID, string $ticketID, CurrentEvent $currentEvent): Response
    {
        $this->denyAccessUnlessGranted(TicketVoter::MANAGE, new TicketAccess($eventID, $ticketID));

        // Le ticket doit exister dans CET événement, sinon l'adresse a été modifiée à la main.
        $ticket = $this->catalog->tickets($eventID)?->findTicket($ticketID) ?? throw $this->createNotFoundException();
        $participants = $this->catalog->participants($ticketID);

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
