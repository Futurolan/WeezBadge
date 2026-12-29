<?php

namespace App\Controller;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class GoogleController extends AppController
{
    #[Route('/connect/google', name: 'connect_google_start', methods: ['GET'])]
    public function start(ClientRegistry $clients): Response
    {
        return $clients->getClient('google')->redirect(['openid', 'email', 'profile'], []);
    }

    /** Adresse de retour de Google, traitée par GoogleAuthenticator. */
    #[Route('/connect/google/check', name: 'connect_google_check', methods: ['GET'])]
    public function check(): Response
    {
        return $this->redirectToRoute('homePage');
    }
}
