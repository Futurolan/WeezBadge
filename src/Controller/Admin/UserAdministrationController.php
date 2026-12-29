<?php

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Entity\User;
use App\Form\UserAclFormType;
use App\Form\UserFormType;
use App\Repository\UserRepository;
use App\Security\Level;
use App\Security\TicketAccess;
use App\Service\CurrentEvent;
use App\Weezevent\Dto\Ticket;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SUPER_ADMIN')]
final class UserAdministrationController extends AppController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/admin/users', name: 'adminUsersListPage', methods: ['GET'])]
    public function list(UserRepository $users): Response
    {
        return $this->render('admin/usersList.html.twig', ['users' => $users->findBy([], ['name' => 'ASC'])]);
    }

    #[Route('/admin/user/new', name: 'adminNewUserPage', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->handleUserForm(new User(), $request, true);
    }

    #[Route('/admin/user/{id<\d+>}/edit', name: 'adminEditUserPage', methods: ['GET', 'POST'])]
    public function edit(User $user, Request $request): Response
    {
        return $this->handleUserForm($user, $request, false);
    }

    #[Route('/admin/user/{id<\d+>}/unlink', name: 'adminUnlinkUser', methods: ['POST'])]
    #[IsCsrfTokenValid('unlink-user')]
    public function unlink(User $user): Response
    {
        $user->unlinkGoogleAccount();
        $this->em->flush();
        $this->addFlash('success', 'Le lien Google sera recréé à la prochaine connexion de '.$user->getEmail().'.');

        return $this->redirectToRoute('adminEditUserPage', ['id' => $user->getId()]);
    }

    #[Route('/admin/user/{id<\d+>}/acl', name: 'adminUserAclPage', methods: ['GET', 'POST'])]
    public function acl(User $user, Request $request, CurrentEvent $currentEvent): Response
    {
        if (Level::User !== $user->getLevel()) {
            $this->addFlash('error', 'Un admin a déjà accès à toutes les catégories.');

            return $this->redirectToRoute('adminUsersListPage');
        }
        $eventId = $currentEvent->eventId();
        if (null === $eventId) {
            $this->addFlash('error', "Choisissez d'abord la catégorie par défaut d'un événement.");

            return $this->redirectToRoute('eventsListPage');
        }

        $current = array_values(array_filter(
            array_map(static fn (Ticket $ticket) => $ticket->id, $currentEvent->tickets()),
            static fn (string $ticketId) => \in_array(new TicketAccess($eventId, $ticketId)->role(), $user->getTicketRoles(), true),
        ));
        $form = $this->createForm(UserAclFormType::class, ['tickets' => $current])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // Les droits des événements précédents sont volontairement retirés.
            /** @var list<string> $tickets */
            $tickets = $form->get('tickets')->getData();
            $user->setTicketAccesses(array_map(static fn (string $ticketId) => new TicketAccess($eventId, $ticketId), $tickets));
            $this->em->flush();
            $this->addFlash('success', 'Les droits de '.$user->getEmail().' ont été enregistrés.');

            return $this->redirectToRoute('adminUsersListPage');
        }

        return $this->render('admin/editUserAcl.html.twig', ['user' => $user, 'event' => $currentEvent->event(), 'form' => $form]);
    }

    private function handleUserForm(User $user, Request $request, bool $isNew): Response
    {
        $form = $this->createForm(UserFormType::class, $user)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($user);
            $this->em->flush();
            $this->addFlash('success', \sprintf("L'utilisateur %s a été %s.", $user->getEmail(), $isNew ? 'créé' : 'modifié'));

            return $this->redirectToRoute('adminUsersListPage');
        }

        $response = $this->render('admin/userForm.html.twig', ['form' => $form, 'user' => $user, 'isNew' => $isNew]);
        if (!$isNew) {
            // Une saisie refusée ne doit pas rester dans l'utilisateur, qui peut être celui de la session.
            $this->em->refresh($user);
        }

        return $response;
    }
}
