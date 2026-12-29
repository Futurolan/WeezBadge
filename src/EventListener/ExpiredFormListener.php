<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;

/** Jeton CSRF invalide : l'action est refusée, avec une explication. Passe avant le pare-feu de Symfony. */
#[AsEventListener(priority: 10)]
final readonly class ExpiredFormListener
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!$event->getThrowable() instanceof InvalidCsrfTokenException) {
            return;
        }
        $session = $event->getRequest()->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('error', "Cette page avait expiré : rien n'a été modifié. Veuillez recommencer.");
        }
        $event->setResponse(new RedirectResponse($this->urls->generate('homePage')));
    }
}
