<?php

namespace App\Tests\Functional;

use App\Entity\Log;
use App\Security\Level;

final class BadgeTest extends AppTestCase
{
    public function testCreateBadge(): void
    {
        $user = $this->logIn(tickets: ['1001']);
        $this->client->request('GET', '/badge/new');
        self::assertSelectorCount(2, '#badge_form_ticketId option');

        $this->client->submitForm('Créer le badge', [
            'badge_form[ticketId]' => '1001',
            'badge_form[badge][firstName]' => 'Zoé',
            'badge_form[badge][lastName]' => 'Lefèvre',
            'badge_form[badge][nickname]' => 'Zed',
            'badge_form[badge][email]' => 'zoe@example.org',
        ]);
        self::assertResponseRedirects('/event/100/ticket/1001');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Badge créé');
        self::assertSelectorTextContains('h1', 'Staff (3)');
        self::assertSelectorTextContains('nav', 'Staff (3)');
        self::assertContains('Zoé «Zed» LEFÈVRE', $this->names('1001'));

        $log = $this->em->getRepository(Log::class)->findOneBy([]);
        self::assertSame($user->getEmail(), $log?->getCreatedEmail());
        self::assertSame(1001, $log->getTicketId());
        self::assertSame(hash('sha256', strtolower('100,Lefèvre,Zoé,zoe@example.org')), $log->getHash());
    }

    public function testAddButtonPreselectsTicket(): void
    {
        $this->logIn(tickets: ['1001']);
        $this->client->request('GET', '/event/100/ticket/1001');
        $this->client->clickLink('Ajouter un badge');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '#badge_form_ticketId option[value="1001"][selected]');

        // Une catégorie interdite n'est ni proposée ni présélectionnée.
        $this->client->request('GET', '/badge/new?ticket=1002');
        self::assertSelectorNotExists('#badge_form_ticketId option[value="1002"]');
        self::assertSelectorNotExists('#badge_form_ticketId option[value="1001"][selected]');
    }

    public function testNoAddButtonOutsideDefaultCategory(): void
    {
        $this->logIn(Level::Admin);
        $this->client->request('GET', '/event/200/ticket/2001');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('main', 'Ajouter un badge');

        $this->client->request('GET', '/event/100');
        self::assertSelectorExists('main a[href="/badge/new?ticket=1001"]');
    }

    public function testCannotCreateInForbiddenTicket(): void
    {
        $this->logIn(tickets: ['1001']);
        $crawler = $this->client->request('GET', '/badge/new');
        $values = $crawler->selectButton('Créer le badge')->form()->getPhpValues();
        $values['badge_form'] = array_replace_recursive($values['badge_form'], ['ticketId' => '1002', 'badge' => ['firstName' => 'A', 'lastName' => 'B', 'email' => 'a@example.org']]);
        $this->client->request('POST', '/badge/new', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $this->names('1002'));
    }

    public function testInvalidBadge(): void
    {
        $this->logIn(tickets: ['1001']);
        $this->client->request('GET', '/badge/new');
        $this->client->submitForm('Créer le badge', ['badge_form[ticketId]' => '1001', 'badge_form[badge][email]' => 'pas-une-adresse']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', "L'adresse e-mail est invalide.");
        self::assertCount(2, $this->names('1001'));
    }

    public function testDeleteBadge(): void
    {
        $this->logIn(tickets: ['1001']);
        $token = $this->client->request('GET', '/event/100/ticket/1001')->filter('#deleteModal [name=_token]')->attr('value');

        // Un participant d'une autre catégorie est introuvable, même avec un jeton valide.
        $this->client->request('POST', '/event/100/ticket/1001/delete/5003', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        self::assertCount(1, $this->names('1002'));

        $this->client->request('POST', '/event/100/ticket/1001/delete/5001', ['_token' => $token]);
        self::assertResponseRedirects('/event/100/ticket/1001');
        self::assertSame(['Bruno Petit'], $this->names('1001'));
    }

    public function testDeletionIsLogged(): void
    {
        $user = $this->logIn(Level::Admin);
        $this->em->persist(new Log($user, 100, 1001, 5001));
        $this->em->flush();
        $token = $this->client->request('GET', '/event/100/ticket/1001')->filter('#deleteModal [name=_token]')->attr('value');
        $this->client->request('POST', '/event/100/ticket/1001/delete/5001', ['_token' => $token]);

        $this->em->clear();
        $log = $this->em->getRepository(Log::class)->findOneBy(['participantId' => 5001]);
        self::assertSame($user->getEmail(), $log?->getDeletedEmail());
        self::assertNotNull($log->getDeletedDate());
    }

    public function testImport(): void
    {
        $this->logIn(tickets: ['1001']);
        $this->client->request('GET', '/badge/import');
        $this->client->submitForm('Vérifier la liste', [
            'import_form[ticketId]' => '1001',
            'import_form[csv]' => "Dupont;Jean;;ACME</script><script>alert(1)</script>;Staff;jean@example.org\nSans;Mail;;;;\nRoux;Léa;;;;lea@example.org",
        ]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-danger', 'Ligne 2');
        self::assertSelectorTextContains('.alert-primary', '2 badges vont être créés');
        self::assertStringNotContainsString('<script>alert(1)', (string) $this->client->getResponse()->getContent());
        self::assertCount(2, $this->names('1001'), 'Rien ne doit être créé avant la confirmation.');

        $this->client->submitForm('Créer les 2 badges');
        self::assertResponseRedirects('/event/100/ticket/1001');
        self::assertCount(4, $this->names('1001'));
        self::assertCount(2, $this->em->getRepository(Log::class)->findAll());
    }

    public function testConfirmImportIsCheckedAgain(): void
    {
        $this->logIn(tickets: ['1001']);
        $crawler = $this->client->request('GET', '/badge/import');
        $values = $crawler->selectButton('Vérifier la liste')->form()->getPhpValues();
        $values['import_form']['csv'] = 'Dupont,Jean,,,,jean@example.org';

        $forbidden = $values;
        $forbidden['import_form']['ticketId'] = '1002';
        $this->client->request('POST', '/badge/import/confirm', $forbidden);
        self::assertResponseStatusCodeSame(422);

        $forged = $values;
        $forged['import_form']['ticketId'] = '1001';
        $forged['import_form']['_token'] = 'faux';
        $this->client->request('POST', '/badge/import/confirm', $forged);
        self::assertResponseStatusCodeSame(422);

        self::assertCount(1, $this->names('1002'));
        self::assertCount(2, $this->names('1001'));
    }

    public function testTeams(): void
    {
        $this->logIn(Level::Admin);
        $this->client->request('GET', '/event/100/ticket/1101');
        self::assertSelectorTextContains('h1', '2 équipes, 3 joueurs');
        self::assertSelectorTextContains('details', 'Les Pixels (2)');
    }

    public function testWeezeventFailureShowsClearPage(): void
    {
        $this->logIn(tickets: ['1001']);
        $this->weezevent->failWith('Weezevent ne répond pas.');
        $this->client->request('GET', '/');
        self::assertResponseStatusCodeSame(502);
        self::assertSelectorTextContains('main', 'Weezevent ne répond pas.');
    }
}
