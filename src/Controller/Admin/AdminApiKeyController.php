<?php

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Journal\Action;
use App\Journal\Journal;
use App\Service\ParameterService;
use App\Weezevent\WeezeventClient;
use App\Weezevent\WeezeventException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SUPER_ADMIN')]
final class AdminApiKeyController extends AppController
{
    #[Route('/admin/apiKey', name: 'adminApiKeyPage', methods: ['GET'])]
    public function index(ParameterService $parameters): Response
    {
        return $this->render('admin/adminApiKeyPage.html.twig', ['hasToken' => '' !== $parameters->getToken()]);
    }

    #[Route('/admin/regenToken', name: 'adminApiRegenTokenApi', methods: ['POST'])]
    #[IsCsrfTokenValid('renew-token')]
    public function renew(WeezeventClient $client, Journal $journal): Response
    {
        try {
            $client->renewToken();
            $journal->record($this->currentUser(), Action::TokenRenewed);
            $this->addFlash('success', 'Le jeton Weezevent a été renouvelé.');
        } catch (WeezeventException $e) {
            $journal->record($this->currentUser(), Action::TokenRenewed, details: [$e->getMessage()], failed: true);
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('adminApiKeyPage');
    }
}
