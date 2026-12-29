<?php

namespace App\Controller;

use App\Service\CurrentEvent;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomePageController extends AppController
{
    #[Route('/', name: 'homePage', methods: ['GET'])]
    public function home(CurrentEvent $currentEvent): Response
    {
        return $this->render('home/home.html.twig', [
            'event' => $currentEvent->event(),
            'tickets' => $currentEvent->allowedTickets(),
        ]);
    }

    #[Route('/login', name: 'loginPage', methods: ['GET'])]
    public function login(): Response
    {
        return null !== $this->getUser() ? $this->redirectToRoute('homePage') : $this->render('home/login.html.twig');
    }
}
