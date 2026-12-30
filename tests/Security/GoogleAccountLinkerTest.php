<?php

namespace App\Tests\Security;

use App\Entity\JournalEntry;
use App\Journal\Action;
use App\Security\AccountRefusedException;
use App\Security\GoogleAccountLinker;
use App\Security\Level;
use App\Tests\Functional\AppTestCase;

final class GoogleAccountLinkerTest extends AppTestCase
{
    private GoogleAccountLinker $linker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->linker = self::getContainer()->get(GoogleAccountLinker::class);
    }

    public function testKnownUserIsLinkedThenRecognizedByGoogleId(): void
    {
        $user = $this->createUser(tickets: ['1001']);
        self::assertSame($user, $this->linker->link('g-1', 'Benevole@Example.org', true, 'Nom Google', null));
        self::assertSame('Nom Google', $user->getName());
        self::assertSame($user, $this->linker->link('g-1', 'nouvelle@example.org', true, null, null));
        self::assertSame(['ROLE_100_1001'], $user->getTicketRoles());
    }

    public function testUnknownUserIsRefused(): void
    {
        $this->expectException(AccountRefusedException::class);
        $this->linker->link('g-1', 'inconnu@example.org', true, 'X', null);
    }

    public function testUnverifiedEmailIsRefused(): void
    {
        $this->createUser();
        $this->expectException(AccountRefusedException::class);
        $this->linker->link('g-1', 'benevole@example.org', false, 'X', null);
    }

    public function testOtherGoogleAccountWithSameEmailIsRefused(): void
    {
        $this->createUser();
        $this->linker->link('g-1', 'benevole@example.org', true, 'X', null);
        $this->expectException(AccountRefusedException::class);
        $this->linker->link('g-2', 'benevole@example.org', true, 'X', null);
    }

    public function testSuperAdminIsCreatedAndPromoted(): void
    {
        $user = $this->linker->link('g-9', 'admin@example.org', true, null, null);
        self::assertSame(Level::SuperAdmin, $user->getLevel());

        $user->setLevel(Level::User);
        $this->linker->link('g-9', 'admin@example.org', true, null, null);
        self::assertSame(Level::SuperAdmin, $user->getLevel());
    }

    /** Parcours complet avec un faux serveur Google, sans la langue du compte (facultative). */
    public function testFullLoginWithoutLocale(): void
    {
        $this->createUser();
        $this->client->request('GET', '/connect/google');
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://accounts.google.com/', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);

        $provider = self::getContainer()->get('knpu.oauth2.client.google')->getOAuth2Provider();
        $provider->setHttpClient(new \GuzzleHttp\Client(['handler' => \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([
            new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], '{"access_token":"x","expires_in":3600}'),
            new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], '{"sub":"g-1","email":"benevole@example.org","email_verified":true,"name":"Nom Google"}'),
        ]))]));

        self::assertIsString($query['state']);
        $this->client->request('GET', '/connect/google/check', ['code' => 'abc', 'state' => $query['state']]);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame(Action::Login, $this->em->getRepository(JournalEntry::class)->findOneBy([])?->getAction());
    }

    public function testForgedStateIsRefused(): void
    {
        $this->client->request('GET', '/connect/google/check', ['code' => 'abc', 'state' => 'faux']);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'La connexion avec Google a échoué');
    }
}
