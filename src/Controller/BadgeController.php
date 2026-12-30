<?php

namespace App\Controller;

use App\Badge\BadgeData;
use App\Badge\BadgeEdit;
use App\Badge\BadgeManager;
use App\Badge\BadgeRequest;
use App\Badge\CsvParser;
use App\Badge\ImportRequest;
use App\Form\BadgeEditFormType;
use App\Form\BadgeFormType;
use App\Form\ImportFormType;
use App\Security\TicketAccess;
use App\Security\TicketVoter;
use App\Service\CurrentEvent;
use App\Weezevent\Dto\Participant;
use App\Weezevent\WeezeventClient;
use App\Weezevent\WeezeventException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class BadgeController extends AppController
{
    private const array PARTICIPANT_REQUIREMENTS = [
        'eventID' => Requirement::DIGITS,
        'ticketID' => Requirement::DIGITS,
        'participantID' => Requirement::DIGITS,
    ];

    public function __construct(
        private readonly BadgeManager $badges,
        private readonly CurrentEvent $currentEvent,
    ) {
    }

    #[Route('/badge/new', name: 'newBadgePage', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $data = new BadgeRequest();
        // Catégorie présélectionnée par les boutons « Ajouter un badge ».
        $ticketId = $request->query->getString('ticket');
        if ($this->currentEvent->canCreateIn((string) $this->currentEvent->eventId(), $ticketId)) {
            $data->ticketId = $ticketId;
        }
        $form = $this->createForm(BadgeFormType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $ticket = $this->allowedTicket((string) $data->ticketId);
            try {
                $this->badges->create($ticket, [$data->badge], $data->notify, $this->currentUser());
                $this->addFlash('success', 'Badge créé avec succès !');

                return $this->redirectToTicket($ticket);
            } catch (WeezeventException $e) {
                $this->addFlash('error', 'Erreur lors de la création du badge. '.$e->getMessage());
            }
        }

        return $this->render('badge/badgeForm.html.twig', ['form' => $form]);
    }

    #[Route('/badge/import', name: 'importBadgesPage', methods: ['GET', 'POST'])]
    public function import(Request $request, CsvParser $parser): Response
    {
        $data = new ImportRequest();
        $form = $this->createForm(ImportFormType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->allowedTicket((string) $data->ticketId);

            return $this->render('badge/badgesConfirm.html.twig', [
                'form' => $form,
                'result' => $parser->parse((string) $data->csv),
                'notify' => $data->notify,
            ]);
        }

        return $this->render('badge/badgesImport.html.twig', ['form' => $form]);
    }

    /** Reçoit la même liste que la page de vérification, et la relit entièrement. */
    #[Route('/badge/import/confirm', name: 'confirmImportBadgesPage', methods: ['POST'])]
    public function confirmImport(Request $request, CsvParser $parser): Response
    {
        $data = new ImportRequest();
        $form = $this->createForm(ImportFormType::class, $data)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('badge/badgesImport.html.twig', ['form' => $form]);
        }

        $ticket = $this->allowedTicket((string) $data->ticketId);
        $badges = $parser->parse((string) $data->csv)->badges;
        if ([] === $badges) {
            $this->addFlash('error', 'Aucun badge valide dans cette liste.');

            return $this->redirectToRoute('importBadgesPage');
        }

        try {
            $this->badges->create($ticket, $badges, $data->notify, $this->currentUser());
        } catch (WeezeventException $e) {
            $this->addFlash('error', "Erreur lors de l'import. ".$e->getMessage());

            return $this->render('badge/badgesImport.html.twig', ['form' => $form]);
        }
        $this->addFlash('success', 1 === \count($badges) ? '1 badge créé.' : \count($badges).' badges créés.');

        return $this->redirectToTicket($ticket);
    }

    #[Route('/event/{eventID}/ticket/{ticketID}/edit/{participantID}', name: 'editBadgePage', requirements: self::PARTICIPANT_REQUIREMENTS, methods: ['GET', 'POST'])]
    public function edit(Request $request, string $eventID, string $ticketID, string $participantID, WeezeventClient $client): Response
    {
        [$ticket, $participant] = $this->participant($eventID, $ticketID, $participantID);
        try {
            $before = $client->getParticipantDetails($ticket->eventId, $participant->id);
        } catch (WeezeventException $e) {
            $this->addFlash('error', "Ce badge n'est pas modifiable pour l'instant. ".$e->getMessage());

            return $this->redirectToTicket($ticket);
        }

        $data = new BadgeEdit(BadgeData::fromParticipant($before));
        $form = $this->createForm(BadgeEditFormType::class, $data)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $changed = $this->badges->update($ticket, $participant, $before, $data->badge, $data->notify, $this->currentUser());
                $this->addFlash('success', match (true) {
                    !$changed => 'Aucune modification à enregistrer.',
                    $data->notify => "Badge modifié. L'envoi par e-mail a été demandé à Weezevent.",
                    default => 'Badge modifié avec succès !',
                });

                return $this->redirectToTicket($ticket);
            } catch (WeezeventException $e) {
                $this->addFlash('error', 'Erreur lors de la modification du badge. '.$e->getMessage());
            }
        }

        return $this->render('badge/badgeEdit.html.twig', ['form' => $form, 'ticket' => $ticket]);
    }

    #[Route('/event/{eventID}/ticket/{ticketID}/resend/{participantID}', name: 'resendBadge', requirements: self::PARTICIPANT_REQUIREMENTS, methods: ['POST'])]
    #[IsCsrfTokenValid('resend-badge')]
    public function resend(string $eventID, string $ticketID, string $participantID): Response
    {
        [$ticket, $participant] = $this->participant($eventID, $ticketID, $participantID);
        try {
            $this->badges->resend($participant, $this->currentUser());
            $this->addFlash('success', "L'envoi du badge par e-mail a été demandé à Weezevent.");
        } catch (WeezeventException $e) {
            $this->addFlash('error', "Erreur lors de l'envoi du badge. ".$e->getMessage());
        }

        return $this->redirectToTicket($ticket);
    }

    #[Route('/event/{eventID}/ticket/{ticketID}/delete/{participantID}', name: 'deleteParticipant', requirements: self::PARTICIPANT_REQUIREMENTS, methods: ['POST'])]
    #[IsCsrfTokenValid('delete-badge')]
    public function delete(string $eventID, string $ticketID, string $participantID): Response
    {
        [$ticket, $participant] = $this->participant($eventID, $ticketID, $participantID);
        try {
            $this->badges->delete($ticket, $participant, $this->currentUser());
            $this->addFlash('success', 'Badge supprimé avec succès !');
        } catch (WeezeventException $e) {
            $this->addFlash('error', 'Erreur lors de la suppression du badge. '.$e->getMessage());
        }

        return $this->redirectToTicket($ticket);
    }

    #[Route('/event/{eventID}/ticket/{ticketID}/pdf/{participantID}', name: 'getPdfBadge', requirements: self::PARTICIPANT_REQUIREMENTS, methods: ['GET'])]
    public function pdf(string $eventID, string $ticketID, string $participantID, WeezeventClient $client): Response
    {
        [$ticket, $participant] = $this->participant($eventID, $ticketID, $participantID);
        try {
            $url = $client->getBadgeUrl($ticket->eventId, $participant->id);
            if (null !== $url) {
                return $this->redirect($url);
            }
            $this->addFlash('error', "Weezevent n'a pas fourni ce badge en PDF.");
        } catch (WeezeventException $e) {
            $this->addFlash('error', 'Erreur lors du téléchargement du badge. '.$e->getMessage());
        }

        return $this->redirectToTicket($ticket);
    }

    /** @return array{TicketAccess, Participant} */
    private function participant(string $eventId, string $ticketId, string $participantId): array
    {
        $ticket = new TicketAccess($eventId, $ticketId);
        $this->denyAccessUnlessGranted(TicketVoter::MANAGE, $ticket);

        return [$ticket, $this->badges->find($ticket, $participantId) ?? throw $this->createNotFoundException()];
    }

    private function allowedTicket(string $ticketId): TicketAccess
    {
        $ticket = new TicketAccess((string) $this->currentEvent->eventId(), $ticketId);
        $this->denyAccessUnlessGranted(TicketVoter::MANAGE, $ticket);

        return $ticket;
    }

    private function redirectToTicket(TicketAccess $ticket): Response
    {
        return $this->redirectToRoute('eventParticipantsByTicketPage', ['eventID' => $ticket->eventId, 'ticketID' => $ticket->ticketId]);
    }
}
