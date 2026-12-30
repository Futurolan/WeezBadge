<?php

namespace App\Tests\Functional;

use App\Entity\JournalEntry;
use App\Entity\User;
use App\Journal\Action;
use App\Journal\Journal;
use App\Security\AccountRefusedException;
use App\Security\Level;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

final class JournalTest extends AppTestCase
{
    /** @return list<JournalEntry> */
    private function entries(): array
    {
        $this->em->clear();

        return $this->em->getRepository(JournalEntry::class)->findBy([], ['id' => 'ASC']);
    }

    /** @return list<Action> */
    private function actions(): array
    {
        return array_map(static fn (JournalEntry $entry) => $entry->getAction(), $this->entries());
    }

    public function testBadgeActions(): void
    {
        $user = $this->logIn(tickets: ['1001']);
        $page = '/event/100/ticket/1001';
        $this->client->request('GET', '/badge/new');
        $this->client->submitForm('Créer le badge', [
            'badge_form[ticketId]' => '1001',
            'badge_form[badge][firstName]' => 'zoé',
            'badge_form[badge][lastName]' => 'lefèvre',
            'badge_form[badge][email]' => 'zoe@example.org',
        ]);
        $this->client->request('GET', $page.'/edit/5001');
        $this->client->submitForm('Enregistrer', ['badge_edit_form[badge][company]' => '', 'badge_edit_form[badge][email]' => 'alice@example.org']);
        $this->client->request('GET', $page.'/edit/5001');
        $this->client->submitForm('Enregistrer');
        $crawler = $this->client->request('GET', $page);
        $this->client->request('POST', $page.'/resend/5001', ['_token' => $crawler->filter('#resendModal [name=_token]')->attr('value')]);
        $this->client->request('GET', $page.'/pdf/5001');
        $token = $crawler->filter('#deleteModal [name=_token]')->attr('value');
        $this->client->request('POST', $page.'/delete/5001', ['_token' => $token]);
        // Badge déjà supprimé chez Weezevent mais encore dans la liste en cache.
        $this->client->request('GET', $page);
        $this->weezevent->deleteParticipant('100', '5002');
        $this->client->request('POST', $page.'/delete/5002', ['_token' => $token]);
        $this->client->request('GET', '/badge/import');
        $this->client->submitForm('Vérifier la liste', ['import_form[ticketId]' => '1001', 'import_form[csv]' => "Dupont;Jean;;;;jean@example.org\nRoux;Léa;;;;lea@example.org"]);
        $this->client->submitForm('Créer les 2 badges');

        self::assertSame(
            [Action::BadgeCreated, Action::BadgeUpdated, Action::BadgeResent, Action::BadgeDownloaded, Action::BadgeDeleted, Action::BadgeDeleted, Action::BadgesImported],
            $this->actions(),
            'Un enregistrement sans modification n\'est pas une action.',
        );
        [$created, $updated, , , $deleted, $failure, $import] = $this->entries();
        self::assertSame([$user->getEmail(), 'Zoé LEFÈVRE', 'STAFF - LAN DE DÉMONSTRATION'], [$created->getActorEmail(), $created->getTarget(), $created->getCategory()]);
        self::assertSame(['Badge n° 5001', 'Adresse : participant-5001@example.org → alice@example.org', 'Société : Association Démo → (vide)'], $updated->getDetails());
        self::assertFalse($deleted->isFailed());
        self::assertTrue($failure->isFailed());
        self::assertContains("Erreur : Weezevent n'a pas supprimé ce badge.", $failure->getDetails());
        self::assertSame(['Jean DUPONT (jean@example.org)', 'Léa ROUX (lea@example.org)', 'Envoi par e-mail demandé'], $import->getDetails());
    }

    public function testAdministrationActions(): void
    {
        $this->logIn(Level::SuperAdmin);
        $this->client->request('GET', '/admin/user/new');
        $this->client->submitForm('Ajouter', ['user_form[name]' => 'Nina', 'user_form[email]' => 'nina@example.org', 'user_form[level]' => 'ROLE_USER']);
        $nina = $this->em->getRepository(User::class)->findOneBy(['email' => 'nina@example.org']) ?? self::fail();
        $url = '/admin/user/'.$nina->getId();
        $this->client->request('GET', $url.'/edit');
        $this->client->submitForm('Enregistrer');
        $form = $this->client->request('GET', $url.'/acl')->selectButton('Enregistrer')->form();
        $values = $form->getPhpValues();
        $values['user_acl_form']['tickets'] = ['1002'];
        $this->client->request('POST', $form->getUri(), $values);
        $this->client->request('GET', $url.'/edit');
        $this->client->submitForm('Enregistrer', ['user_form[level]' => 'ROLE_ADMIN']);
        $this->client->request('GET', '/event/100');
        $this->client->submitForm('Définir par défaut');
        $this->client->request('GET', '/admin/apiKey');
        $this->client->submitForm('Renouveler le jeton');

        self::assertSame([Action::UserCreated, Action::UserRights, Action::UserUpdated, Action::DefaultCategory, Action::TokenRenewed], $this->actions());
        [, $rights, $updated, , $token] = $this->entries();
        self::assertSame(['Accès ajouté : PRESSE'], $rights->getDetails());
        self::assertSame(['Rôle : Utilisateur → Admin'], $updated->getDetails());
        self::assertSame([], $token->getDetails());
    }

    public function testDeletedUserLosesAccessAndStaysInJournal(): void
    {
        $volunteer = $this->logIn(tickets: ['1001']);
        $id = $volunteer->getId();
        $this->client->request('GET', '/event/100/ticket/1001/pdf/5001');
        $session = $this->client->getCookieJar()->all();

        $admin = $this->createUser(Level::SuperAdmin, email: 'chef@example.org');
        $main = $this->createUser(Level::SuperAdmin, email: 'admin@example.org');
        // Autre navigateur : sans cela, la session du bénévole deviendrait celle de l'admin.
        $this->client->getCookieJar()->clear();
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/users');
        self::assertSelectorCount(1, '[data-bs-target="#deleteModal"]');
        $token = $crawler->filter('#deleteModal [name=_token]')->attr('value');

        $this->client->request('POST', '/admin/user/'.$id.'/delete');
        self::assertNotNull($this->em->find(User::class, $id), 'Un jeton CSRF est exigé.');
        foreach ([$admin, $main] as $protected) {
            $this->client->request('POST', '/admin/user/'.$protected->getId().'/delete', ['_token' => $token]);
            $this->client->followRedirect();
            self::assertSelectorExists('.alert-danger');
        }
        $this->client->request('POST', '/admin/user/'.$id.'/delete', ['_token' => $token]);
        self::assertResponseRedirects('/admin/users');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'benevole@example.org a été supprimé');
        self::assertSame(2, $this->em->getRepository(User::class)->count([]));

        $this->client->request('GET', '/admin/journal?actor=benevole@example.org');
        self::assertSelectorTextContains('tbody', 'Badge téléchargé');
        $this->client->request('GET', '/admin/journal?action=user_deleted');
        self::assertSelectorCount(1, 'tbody tr');
        self::assertSelectorTextContains('tbody', 'Bénévole (benevole@example.org)');

        // La session encore ouverte de la personne supprimée ne sert plus à rien.
        $this->client->getCookieJar()->clear();
        foreach ($session as $cookie) {
            $this->client->getCookieJar()->set($cookie);
        }
        $this->client->request('GET', '/event/100/ticket/1001');
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testOnlySuperAdminDeletesUsers(): void
    {
        $this->logIn(Level::Admin);
        $other = $this->createUser(email: 'autre@example.org');
        $this->client->request('POST', '/admin/user/'.$other->getId().'/delete');
        self::assertResponseStatusCodeSame(403);
    }

    public function testJournalPage(): void
    {
        $volunteer = $this->logIn(tickets: ['1001']);
        $this->client->request('GET', '/admin/journal');
        self::assertResponseStatusCodeSame(403);

        $admin = $this->createUser(Level::Admin, email: 'admin2@example.org');
        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin');
        $this->client->clickLink('Journal');
        self::assertSelectorTextContains('.alert', 'Aucune action enregistrée');

        $journal = self::getContainer()->get(Journal::class);
        for ($i = 1; $i <= 51; ++$i) {
            $journal->record($volunteer, Action::BadgeCreated, 'Badge '.$i);
        }
        $journal->record($admin, Action::BadgeDeleted, '<b>Élodie</b>', '100% Staff');
        $crawler = $this->client->request('GET', '/admin/journal');
        self::assertSelectorCount(50, 'tbody tr');
        self::assertStringContainsString('<b>Élodie</b>', $crawler->filter('tbody tr')->first()->text());
        $this->client->clickLink('Plus anciennes');
        self::assertSelectorCount(2, 'tbody tr');

        $today = date('Y-m-d');
        foreach ([
            'action=badge_deleted' => 1, 'actor=benevole@example.org' => 50, 'text=elodie' => 1, 'text=100%25' => 1, 'text=%25' => 1, 'text=5_' => 0,
            'from='.$today.'&to='.$today.'&action=badge_deleted' => 1, 'to=2020-01-01' => 0,
            'action=inconnue&from=hier&page=abc' => 50, 'page=99' => 2, 'text[]=x&actor[]=x' => 50,
        ] as $query => $expected) {
            $this->client->request('GET', '/admin/journal?'.$query);
            self::assertResponseIsSuccessful($query);
            self::assertSelectorCount($expected, 'tbody tr', $query);
        }
    }

    public function testLoginAndRefusal(): void
    {
        $user = $this->createUser();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        $authenticator = self::createStub(AuthenticatorInterface::class);
        $request = new Request();
        $dispatcher->dispatch(new LoginFailureEvent(new AccountRefusedException('Refusé.', 'inconnu@example.org'), $authenticator, $request, null, 'main'));

        $this->client->loginUser($user);
        $this->client->request('GET', '/');
        $this->client->click($this->client->getCrawler()->selectLink('Déconnexion')->link());

        [$refusal, $logout] = $this->entries();
        self::assertSame([Action::LoginRefused, 'inconnu@example.org', null], [$refusal->getAction(), $refusal->getTarget(), $refusal->getActorEmail()]);
        self::assertSame([Action::Logout, 'benevole@example.org'], [$logout->getAction(), $logout->getActorEmail()]);
    }

    public function testPurgeAfterTwelveMonths(): void
    {
        $user = $this->createUser();
        $journal = self::getContainer()->get(Journal::class);
        foreach (['-13 months', '-11 months'] as $age) {
            $journal->record($user, Action::Login, $age);
            $this->em->getConnection()->executeStatement('UPDATE journal SET date = ? WHERE target = ?', [new \DateTimeImmutable($age)->format('Y-m-d H:i:s'), $age]);
        }
        $kernel = self::$kernel ?? self::fail();
        $command = new CommandTester(new Application($kernel)->find('app:journal:purge'));
        self::assertSame(0, $command->execute([]));
        self::assertSame(['-11 months'], array_map(static fn (JournalEntry $entry) => $entry->getTarget(), $this->entries()));
    }
}
