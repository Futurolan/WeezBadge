<?php

namespace App\EventListener;

use App\Entity\User;
use App\Journal\Action;
use App\Journal\Journal;
use App\Security\AccountRefusedException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/** Inscrit les connexions et les déconnexions dans le journal. */
final readonly class LoginJournalListener
{
    public function __construct(private Journal $journal)
    {
    }

    #[AsEventListener]
    public function onLogin(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof User) {
            $this->journal->record($user, Action::Login);
        }
    }

    /** Seulement les vrais comptes Google sans accès : les autres échecs peuvent être provoqués par n'importe qui. */
    #[AsEventListener]
    public function onRefusal(LoginFailureEvent $event): void
    {
        $exception = $event->getException();
        if ($exception instanceof AccountRefusedException) {
            $this->journal->record(null, Action::LoginRefused, $exception->email, details: [$exception->getMessage()], failed: true);
        }
    }

    #[AsEventListener]
    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if ($user instanceof User) {
            $this->journal->record($user, Action::Logout);
        }
    }
}
