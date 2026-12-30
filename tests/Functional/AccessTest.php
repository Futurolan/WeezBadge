<?php

namespace App\Tests\Functional;

use App\Security\Level;
use PHPUnit\Framework\Attributes\DataProvider;

final class AccessTest extends AppTestCase
{
    /** @return iterable<string, array{string}> */
    public static function protectedPages(): iterable
    {
        foreach (['/', '/events', '/event/100', '/event/100/ticket/1001', '/event/100/ticket/1001/pdf/5001', '/badge/new', '/badge/import', '/admin', '/admin/users', '/admin/journal', '/admin/apiKey'] as $url) {
            yield $url => [$url];
        }
    }

    #[DataProvider('protectedPages')]
    public function testAnonymousIsSentToLogin(string $url): void
    {
        $this->client->request('GET', $url);
        self::assertResponseRedirects('/login');
    }

    public function testPublicPages(): void
    {
        $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('footer', 'WeezBadge dev');
        $this->client->request('GET', '/healthz');
        self::assertResponseIsSuccessful();
    }

    public function testVolunteerOnlySeesOwnTicket(): void
    {
        $this->logIn(tickets: ['1001']);

        $this->client->request('GET', '/event/100/ticket/1001');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Alice MARTIN');
        self::assertSelectorTextNotContains('nav', 'Presse');

        $this->client->request('GET', '/event/100/ticket/1002');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/event/200/ticket/2001');
        self::assertResponseStatusCodeSame(403);
    }

    /** Droit sur 1001 mais participant de 1002 : l'adresse a été modifiée à la main. */
    public function testParticipantMustBelongToTicket(): void
    {
        $this->logIn(tickets: ['1001']);

        $this->client->request('GET', '/event/100/ticket/1001/pdf/5003');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/event/100/ticket/1001/pdf/5001');
        self::assertResponseRedirects('https://www.example.org/faux-badge/5001.pdf');
        $this->client->request('GET', '/event/100/ticket/1002/pdf/5003');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCannotMixEvents(): void
    {
        $this->logIn(Level::Admin);
        $this->client->request('GET', '/event/100/ticket/2001');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/event/200/ticket/2001');
        self::assertResponseIsSuccessful();
    }

    /** @return iterable<string, array{Level, string, int}> */
    public static function adminPages(): iterable
    {
        foreach (['/events' => Level::Admin, '/event/100' => Level::Admin, '/admin' => Level::Admin, '/admin/users' => Level::SuperAdmin, '/admin/user/new' => Level::SuperAdmin, '/admin/apiKey' => Level::SuperAdmin] as $url => $required) {
            foreach (Level::cases() as $level) {
                $allowed = Level::SuperAdmin === $level || $level === $required;
                yield $level->value.' '.$url => [$level, $url, $allowed ? 200 : 403];
            }
        }
    }

    #[DataProvider('adminPages')]
    public function testAdminPages(Level $level, string $url, int $status): void
    {
        $this->logIn($level);
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame($status);
    }

    public function testWritesRefuseGetAndMissingToken(): void
    {
        $this->logIn(Level::SuperAdmin);

        $this->client->request('GET', '/event/100/ticket/1001/delete/5001');
        self::assertResponseStatusCodeSame(405);
        foreach (['/event/100/ticket/1001/delete/5001', '/admin/setDefaultCategory', '/admin/regenToken'] as $url) {
            $this->client->request('POST', $url, ['_token' => 'faux']);
            self::assertResponseRedirects('/', message: $url);
            $this->client->followRedirect();
            self::assertSelectorTextContains('.alert-danger', "rien n'a été modifié");
        }
        self::assertContains('Alice Martin', $this->names('1001'));
    }

    public function testDevLoginDoesNotExistOutsideDev(): void
    {
        $this->client->request('GET', '/_dev/login/super-admin');
        self::assertResponseStatusCodeSame(404);
    }

    public function testRemovedRightsApplyToOpenSession(): void
    {
        $user = $this->logIn(tickets: ['1001']);
        $this->client->request('GET', '/event/100/ticket/1001');
        self::assertResponseIsSuccessful();

        $this->em->getConnection()->update('user', ['roles' => '["ROLE_USER"]'], ['id' => $user->getId()]);
        $this->em->clear();
        $this->client->request('GET', '/event/100/ticket/1001');
        self::assertNotSame(200, $this->client->getResponse()->getStatusCode());
    }
}
