<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Security\Level;
use App\Service\CurrentEvent;

final class AdminTest extends AppTestCase
{
    private function reload(User $user): User
    {
        $this->em->clear();

        return $this->em->find(User::class, $user->getId()) ?? self::fail('Utilisateur absent.');
    }

    public function testCreateUser(): void
    {
        $this->logIn(Level::SuperAdmin);
        $this->client->request('GET', '/admin/user/new');
        $this->client->submitForm('Ajouter', ['user_form[name]' => 'Nina', 'user_form[email]' => 'Nina@Example.org', 'user_form[level]' => 'ROLE_USER']);
        self::assertResponseRedirects('/admin/users');
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'nina@example.org']);
        self::assertSame(Level::User, $user?->getLevel());
    }

    public function testDuplicateEmailIsRefused(): void
    {
        $this->logIn(Level::SuperAdmin);
        $this->client->request('GET', '/admin/user/new');
        $this->client->submitForm('Ajouter', ['user_form[name]' => 'X', 'user_form[email]' => 'benevole@example.org', 'user_form[level]' => 'ROLE_USER']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Un utilisateur a déjà cette adresse.');
    }

    public function testInvalidSelfEditKeepsSession(): void
    {
        $user = $this->logIn(Level::SuperAdmin);
        $this->client->request('GET', '/admin/user/'.$user->getId().'/edit');
        $this->client->submitForm('Enregistrer', ['user_form[email]' => 'pas-une-adresse']);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('GET', '/admin/users');
        self::assertResponseIsSuccessful();
    }

    public function testEditingUserKeepsTicketRights(): void
    {
        $this->logIn(Level::SuperAdmin);
        $volunteer = $this->createUser(tickets: ['1001'], email: 'autre@example.org');
        $this->client->request('GET', '/admin/user/'.$volunteer->getId().'/edit');
        $this->client->submitForm('Enregistrer', ['user_form[name]' => 'Nouveau nom']);

        $volunteer = $this->reload($volunteer);
        self::assertSame('Nouveau nom', $volunteer->getName());
        self::assertSame(['ROLE_100_1001'], $volunteer->getTicketRoles());
    }

    public function testEditRights(): void
    {
        $this->logIn(Level::SuperAdmin);
        $volunteer = $this->createUser(tickets: ['1001'], email: 'autre@example.org');
        $crawler = $this->client->request('GET', '/admin/user/'.$volunteer->getId().'/acl');
        self::assertCount(3, $crawler->filter('input[type=checkbox]'));
        self::assertCount(1, $crawler->filter('input[type=checkbox][checked]'));

        $form = $crawler->selectButton('Enregistrer')->form();
        $values = $form->getPhpValues();
        $values['user_acl_form']['tickets'] = ['1002', '1003'];
        $this->client->request('POST', $form->getUri(), $values);
        self::assertResponseRedirects('/admin/users');
        self::assertEqualsCanonicalizing(['ROLE_100_1002', 'ROLE_100_1003'], $this->reload($volunteer)->getTicketRoles());
    }

    public function testChooseDefaultCategory(): void
    {
        $this->logIn(Level::Admin);
        $this->client->request('GET', '/event/100');
        self::assertSelectorTextContains('.border-success', 'Badges');
        $this->client->submitForm('Définir par défaut');
        self::assertResponseRedirects('/event/100');
        self::assertSame('11', self::getContainer()->get(CurrentEvent::class)->categoryId());
    }

    public function testFreshInstallWithoutDefaultEvent(): void
    {
        $this->em->getConnection()->executeStatement('DELETE FROM parameter');
        $this->em->clear();
        $this->logIn(Level::SuperAdmin);
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('h1', 'Aucun événement sélectionné');
        foreach (['/badge/new', '/badge/import', '/admin/users', '/event/100'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
    }

    public function testRenewToken(): void
    {
        $this->logIn(Level::SuperAdmin);
        $this->client->request('GET', '/admin/apiKey');
        $this->client->submitForm('Renouveler le jeton');
        self::assertResponseRedirects('/admin/apiKey');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'renouvelé');
    }
}
