<?php

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Entity\User;
use App\Form\UserAclFormType;
use App\Form\UserFormType;
use App\Journal\Action;
use App\Journal\Journal;
use App\Repository\UserRepository;
use App\Security\GoogleAccountLinker;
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
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Journal $journal,
        private readonly GoogleAccountLinker $linker,
    ) {
    }

    #[Route('/admin/users', name: 'adminUsersListPage', methods: ['GET'])]
    public function list(UserRepository $users): Response
    {
        $all = $users->findBy([], ['name' => 'ASC']);

        return $this->render('admin/usersList.html.twig', [
            'users' => $all,
            'undeletable' => array_map(
                static fn (User $user) => $user->getId(),
                array_filter($all, fn (User $user) => null !== $this->deletionRefusal($user)),
            ),
        ]);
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
        $this->journal->record($this->currentUser(), Action::UserUnlinked, self::label($user));
        $this->addFlash('success', 'Le lien Google sera recréé à la prochaine connexion de '.$user->getEmail().'.');

        return $this->redirectToRoute('adminEditUserPage', ['id' => $user->getId()]);
    }

    /** Le journal garde le nom et l'adresse. Une session ouverte est fermée à la page suivante. */
    #[Route('/admin/user/{id<\d+>}/delete', name: 'adminDeleteUser', methods: ['POST'])]
    #[IsCsrfTokenValid('delete-user')]
    public function delete(User $user): Response
    {
        $refusal = $this->deletionRefusal($user);
        if (null !== $refusal) {
            $this->addFlash('error', $refusal);

            return $this->redirectToRoute('adminUsersListPage');
        }
        $this->em->remove($user);
        $this->journal->record($this->currentUser(), Action::UserDeleted, self::label($user), details: ['Rôle : '.$user->getLevel()->label()]);
        $this->addFlash('success', \sprintf("L'utilisateur %s a été supprimé.", $user->getEmail()));

        return $this->redirectToRoute('adminUsersListPage');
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
            $before = $user->getTicketRoles();
            $user->setTicketAccesses(array_map(static fn (string $ticketId) => new TicketAccess($eventId, $ticketId), $tickets));
            $changes = self::rightsChanges($before, $user->getTicketRoles(), $eventId, $currentEvent->tickets());
            if ([] !== $changes) {
                $this->journal->record($this->currentUser(), Action::UserRights, self::label($user), $currentEvent->event()->name ?? '', $changes);
            }
            $this->addFlash('success', 'Les droits de '.$user->getEmail().' ont été enregistrés.');

            return $this->redirectToRoute('adminUsersListPage');
        }

        return $this->render('admin/editUserAcl.html.twig', ['user' => $user, 'event' => $currentEvent->event(), 'form' => $form]);
    }

    private function handleUserForm(User $user, Request $request, bool $isNew): Response
    {
        $describe = static fn (User $user) => ['Nom' => $user->getName(), 'Adresse' => $user->getEmail(), 'Rôle' => $user->getLevel()->label()];
        $before = $describe($user);
        $form = $this->createForm(UserFormType::class, $user)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($user);
            $after = $describe($user);
            $changes = array_diff_assoc($after, $before);
            if ($isNew) {
                $this->journal->record($this->currentUser(), Action::UserCreated, self::label($user), details: ['Rôle : '.$after['Rôle']]);
            } elseif ([] !== $changes) {
                $details = array_map(static fn (string $field) => Journal::change($field, $before[$field], $after[$field]), array_keys($changes));
                $this->journal->record($this->currentUser(), Action::UserUpdated, self::label($user), details: $details);
            }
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

    private function deletionRefusal(User $user): ?string
    {
        return match (true) {
            $user->getId() === $this->currentUser()->getId() => 'Vous ne pouvez pas supprimer votre propre compte.',
            $this->linker->isMainSuperAdmin($user->getEmail()) => 'Ce compte est le super admin défini sur le serveur : il serait recréé à sa prochaine connexion.',
            default => null,
        };
    }

    private static function label(User $user): string
    {
        return \sprintf('%s (%s)', $user->getName(), $user->getEmail());
    }

    /**
     * @param list<string> $before
     * @param list<string> $after
     * @param list<Ticket> $tickets
     *
     * @return list<string>
     */
    private static function rightsChanges(array $before, array $after, string $eventId, array $tickets): array
    {
        $names = [];
        foreach ($tickets as $ticket) {
            $names[new TicketAccess($eventId, $ticket->id)->role()] = $ticket->name;
        }
        // Une catégorie d'un événement précédent n'a plus de nom ici : on garde ses numéros.
        $name = static fn (string $role) => $names[$role] ?? \sprintf('catégorie %3$s de l\'événement %2$s', ...explode('_', $role));

        return [
            ...array_map(static fn (string $role) => 'Accès ajouté : '.$name($role), array_values(array_diff($after, $before))),
            ...array_map(static fn (string $role) => 'Accès retiré : '.$name($role), array_values(array_diff($before, $after))),
        ];
    }
}
