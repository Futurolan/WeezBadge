<?php

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Journal\Action;
use App\Journal\Journal;
use App\Service\CurrentEvent;
use App\Service\WeezeventCatalog;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminController extends AppController
{
    #[Route('/admin', name: 'adminPage', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/adminPage.html.twig');
    }

    #[Route('/admin/setDefaultCategory', name: 'adminSetDefaultCategory', methods: ['POST'])]
    #[IsCsrfTokenValid('default-category')]
    public function setDefaultCategory(Request $request, CurrentEvent $currentEvent, WeezeventCatalog $catalog, Journal $journal): Response
    {
        $eventId = $request->request->getString('eventID');
        $categoryId = $request->request->getString('categoryID');
        $event = $catalog->tickets($eventId);
        $category = $event?->findCategory($categoryId) ?? throw $this->createNotFoundException();

        $currentEvent->choose($eventId, $category->id);
        $journal->record($this->currentUser(), Action::DefaultCategory, $category->name, $event->name);
        // Un événement tout juste créé chez Weezevent peut manquer dans la liste gardée une heure.
        $catalog->forgetEvents();
        $this->addFlash('success', \sprintf('« %s » est maintenant la catégorie par défaut.', $category->name));

        return $this->redirectToRoute('eventTicketsListPage', ['eventID' => $eventId]);
    }
}
