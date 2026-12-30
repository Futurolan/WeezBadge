<?php

namespace App\Tests\Functional;

use App\Entity\JournalEntry;
use App\Entity\Log;
use App\Entity\Parameter;
use App\Entity\User;
use App\Security\Level;
use App\Security\TicketAccess;
use App\Service\CurrentEvent;
use App\Weezevent\FakeWeezeventClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Faux Weezevent : événement 100, catégorie 10, badges 1001 (STAFF), 1002 (PRESSE), 1003 (EXPOSANTS). */
abstract class AppTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;
    protected FakeWeezeventClient $weezevent;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        foreach ([JournalEntry::class, Log::class, Parameter::class, User::class] as $class) {
            $this->em->createQuery('DELETE FROM '.$class)->execute();
        }
        $this->clearCache();
        $this->weezevent = self::getContainer()->get(FakeWeezeventClient::class);
        $this->weezevent->reset();
        self::getContainer()->get(CurrentEvent::class)->choose('100', '10');
    }

    protected function clearCache(): void
    {
        self::getContainer()->get('cache.app')->clear();
    }

    /** @param list<string> $tickets */
    protected function createUser(Level $level = Level::User, array $tickets = [], string $email = 'benevole@example.org'): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setName('Bénévole');
        $user->setLevel($level);
        if ([] !== $tickets) {
            $user->setTicketAccesses(array_map(static fn (string $id) => new TicketAccess('100', $id), $tickets));
        }
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /** @param list<string> $tickets */
    protected function logIn(Level $level = Level::User, array $tickets = []): User
    {
        $user = $this->createUser($level, $tickets);
        $this->client->loginUser($user);

        return $user;
    }

    /** @return list<string> */
    protected function names(string $ticketId): array
    {
        return array_map(static fn ($participant) => $participant->firstName.' '.$participant->lastName, $this->weezevent->getParticipantsByTicket($ticketId));
    }
}
