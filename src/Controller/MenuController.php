<?php

namespace App\Controller;

use App\Service\CurrentEvent;
use App\Weezevent\WeezeventException;
use Symfony\Component\HttpFoundation\Response;

/** Menu affiché sur toutes les pages, y compris les pages d'erreur. */
final class MenuController extends AppController
{
    public function menu(CurrentEvent $currentEvent): Response
    {
        try {
            $tickets = $currentEvent->allowedTickets();
        } catch (WeezeventException) {
            $tickets = [];
        }

        return $this->render('menu/menu.html.twig', ['tickets' => $tickets, 'eventId' => $currentEvent->eventId()]);
    }
}
