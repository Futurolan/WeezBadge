<?php

namespace App\Tests\Functional;

use App\Entity\Log;
use App\Security\Level;
use App\Weezevent\Dto\NewParticipant;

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

    public function testEditBadge(): void
    {
        $this->logIn(tickets: ['1001']);
        $this->client->request('GET', '/event/100/ticket/1001/edit/5001');
        self::assertInputValueSame('badge_edit_form[badge][email]', 'participant-5001@example.org');
        self::assertInputValueSame('badge_edit_form[badge][company]', 'Association Démo');

        $this->client->submitForm('Enregistrer', ['badge_edit_form[badge][nickname]' => 'Ali', 'badge_edit_form[badge][position]' => '']);
        self::assertResponseRedirects('/event/100/ticket/1001');
        self::assertSame(['Alice «Ali» Martin', 'Bruno Petit'], $this->names('1001'));
        $details = $this->weezevent->getParticipantDetails('100', '5001');
        self::assertSame(['Association Démo', ''], [$details->company, $details->position]);
        self::assertSame([], $this->weezevent->sentTo(), 'Aucun e-mail sans demande.');

        // Le pseudonyme est relu, puis peut être retiré.
        $this->client->request('GET', '/event/100/ticket/1001/edit/5001');
        self::assertInputValueSame('badge_edit_form[badge][firstName]', 'Alice');
        $this->client->submitForm('Enregistrer', [
            'badge_edit_form[badge][nickname]' => '',
            'badge_edit_form[badge][email]' => 'alice@example.org',
            'badge_edit_form[notify]' => true,
        ]);
        self::assertSame(['Alice Martin', 'Bruno Petit'], $this->names('1001'));
        self::assertSame(['alice@example.org'], $this->weezevent->sentTo());
    }

    public function testEditIsCheckedAndProtected(): void
    {
        $this->logIn(tickets: ['1001']);
        foreach (['/event/100/ticket/1001/edit/5003' => 404, '/event/100/ticket/1002/edit/5003' => 403] as $url => $status) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame($status);
        }
        $this->client->request('GET', '/event/100/ticket/1001/edit/5001');
        $this->client->submitForm('Enregistrer', ['badge_edit_form[badge][email]' => 'pas-une-adresse']);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/event/100/ticket/1001/edit/5001');
        $this->client->submitForm('Enregistrer');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Aucune modification');
    }

    public function testResendBadge(): void
    {
        $this->logIn(tickets: ['1001']);
        $crawler = $this->client->request('GET', '/event/100/ticket/1001');
        self::assertSelectorExists('[data-url="/event/100/ticket/1001/resend/5001"][data-email="participant-5001@example.org"]');
        $token = $crawler->filter('#resendModal [name=_token]')->attr('value');

        $this->client->request('POST', '/event/100/ticket/1001/resend/5001');
        self::assertSame([], $this->weezevent->sentTo(), 'Un jeton CSRF est exigé.');
        $this->client->request('POST', '/event/100/ticket/1001/resend/5003', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/event/100/ticket/1002/resend/5003', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/event/100/ticket/1001/resend/5001', ['_token' => $token]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'demandé à Weezevent');
        self::assertSame(['participant-5001@example.org'], $this->weezevent->sentTo());
        self::assertSame(['Alice Martin', 'Bruno Petit'], $this->names('1001'));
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

    public function testNamesAreNormalizedOnlyWhenEntered(): void
    {
        $this->logIn(tickets: ['1003']);
        // Badge existant, à la casse d'origine : seul ce que la personne touche est corrigé.
        [$id] = $this->weezevent->addParticipants([new NewParticipant(100, 1003, 'd@example.org', 'McDonald', 'DeAndre', null, null, false)]);
        $url = '/event/100/ticket/1003/edit/'.$id;
        $this->client->request('GET', $url);
        $this->client->submitForm('Enregistrer', ['badge_edit_form[badge][nickname]' => 'xX_Dré']);
        self::assertSame(['DeAndre «xX_Dré» McDonald'], $this->names('1003'));
        $this->client->request('GET', $url);
        $this->client->submitForm('Enregistrer', ['badge_edit_form[badge][firstName]' => 'jean  pierre']);
        self::assertSame(['Jean Pierre «xX_Dré» McDonald'], $this->names('1003'));

        $this->client->request('GET', '/badge/import');
        $this->client->submitForm('Vérifier la liste', ['import_form[ticketId]' => '1003', 'import_form[csv]' => 'lefèvre;MARIE-ÈVE;;iPhone Club;;m@example.org']);
        self::assertSelectorTextContains('.card-header', 'Marie-Ève LEFÈVRE');
        $this->client->submitForm('Créer le badge');
        self::assertContains('Marie-Ève LEFÈVRE', $this->names('1003'));
    }

    public function testChangesAreVisibleToOthersDespiteTheCache(): void
    {
        $page = '/event/100/ticket/1001';
        $this->logIn(tickets: ['1001']);
        $other = $this->createUser(tickets: ['1001'], email: 'autre@example.org');
        $refresh = $this->client->request('GET', $page)->filter('form[action$="/refresh"] [name=_token]')->attr('value');

        // Changement fait directement chez Weezevent : invisible jusqu'à « Actualiser ».
        $this->weezevent->deleteParticipant('100', '5002');
        $this->client->request('GET', $page);
        self::assertSelectorTextContains('main', 'Bruno PETIT');
        $this->client->request('POST', $page.'/refresh', ['_token' => $refresh]);
        self::assertResponseRedirects($page);
        $this->client->followRedirect();
        self::assertSelectorTextNotContains('main', 'Bruno PETIT');
        $this->client->request('POST', '/event/100/ticket/1002/refresh', ['_token' => $refresh]);
        self::assertResponseStatusCodeSame(403);

        // Changement fait dans WeezBadge : visible aussitôt par une autre personne.
        $this->client->request('GET', $page.'/edit/5001');
        $this->client->submitForm('Enregistrer', ['badge_edit_form[badge][firstName]' => 'Alicia']);
        $this->client->loginUser($other);
        $this->client->request('GET', $page);
        self::assertSelectorTextContains('main', 'Alicia MARTIN');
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
