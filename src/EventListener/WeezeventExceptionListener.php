<?php

namespace App\EventListener;

use App\Weezevent\WeezeventException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Twig\Environment;
use Twig\Error\RuntimeError;

/** Affiche une page claire quand Weezevent ne répond pas ou refuse l'accès. */
#[AsEventListener]
final readonly class WeezeventExceptionListener
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if ($exception instanceof RuntimeError) {
            $exception = $exception->getPrevious();
        }
        if ($exception instanceof WeezeventException && $event->isMainRequest()) {
            $event->setResponse(new Response(
                $this->twig->render('home/apiError.html.twig', ['message' => $exception->getMessage()]),
                Response::HTTP_BAD_GATEWAY,
            ));
        }
    }
}
