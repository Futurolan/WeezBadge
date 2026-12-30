<?php

namespace App\Tests\Weezevent;

use App\Service\ParameterService;
use App\Tests\Functional\AppTestCase;
use App\Weezevent\Dto\NewParticipant;
use App\Weezevent\Dto\ParticipantDetails;
use App\Weezevent\Dto\ParticipantUpdate;
use App\Weezevent\HttpWeezeventClient;
use App\Weezevent\WeezeventException;
use Psr\Log\AbstractLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Réponses simulées d'après la documentation officielle. Aucun appel réel. */
final class HttpWeezeventClientTest extends AppTestCase
{
    /** @var list<array{method: string, url: string, body: string}> */
    private array $requests = [];
    private string $logs = '';
    private ParameterService $parameters;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parameters = self::getContainer()->get(ParameterService::class);
        $this->parameters->set(ParameterService::API_TOKEN, 'ancien-jeton');
    }

    private function http(MockResponse ...$responses): HttpWeezeventClient
    {
        $logger = new class(function (string $line): void { $this->logs .= $line; }) extends AbstractLogger {
            public function __construct(private readonly \Closure $write)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                ($this->write)($message.json_encode($context));
            }
        };
        $mock = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses) {
            $this->requests[] = ['method' => $method, 'url' => urldecode($url), 'body' => urldecode(\is_string($options['body'] ?? null) ? $options['body'] : '')];

            return array_shift($responses) ?? throw new \LogicException('Appel inattendu : '.$method);
        }, 'https://api.weezevent.com/');

        return new HttpWeezeventClient($mock, $this->parameters, new ArrayAdapter(), $logger, 'CLE-SECRETE', 'compte', 'MOT-DE-PASSE');
    }

    private static function participant(): NewParticipant
    {
        return new NewParticipant(100, 1001, 'jean@example.org', 'DUPONT', 'Jean', 'ACME', null, true);
    }

    public function testReadsDocumentedResponses(): void
    {
        $client = $this->http(
            new JsonMockResponse(['events' => [['id' => 13824, 'name' => 'Event 1', 'date' => ['start' => '2011-10-10 00:00:00', 'end' => ''], 'participants' => 0]]]),
            new JsonMockResponse(['events' => [['id' => 11435, 'name' => 'Event 1', 'tickets' => [['id' => 'ABC', 'name' => 'Externe']], 'categories' => [['id' => '11745', 'name' => 'Cat', 'tickets' => [['id' => '44272', 'name' => 'b2', 'price' => 9.99, 'participants' => 99, 'quota' => 5]], 'categories' => [['id' => '11746', 'name' => 'Sous', 'tickets' => [['id' => 65632, 'name' => 'b3']]]]]]]]]),
            new JsonMockResponse(['participants' => [['id_participant' => 7759645, 'id_event' => 49015, 'id_ticket' => '198251', 'barcode' => '66abc', 'create_date' => '2014-01-23 12:41:55', 'owner' => ['first_name' => 'A', 'last_name' => 'B'], 'answers' => [['label' => 'Société', 'value' => 'ACME']]]]]),
        );

        $event = $client->getEvents(true)[0];
        self::assertSame(['13824', null], [$event->id, $event->end]);

        $tickets = $client->getEventTickets('11435');
        self::assertSame(5, $tickets?->findTicket('44272')?->quota);
        self::assertNotNull($tickets->findTicket('65632'));
        self::assertNotNull($tickets->findTicket('ABC'));
        self::assertSame('Cat / Sous', $tickets->findCategory('11746')?->name);

        $participant = $client->getParticipantsByTicket('198251')[0];
        self::assertSame(['7759645', '49015', 'ACME'], [$participant->id, $participant->eventId, $participant->answers[0]->value]);

        self::assertSame('https://api.weezevent.com/events?api_key=CLE-SECRETE&access_token=ancien-jeton&include_closed=true&include_without_sales=1', $this->requests[0]['url']);
        self::assertStringContainsString('id_event[0]=11435', $this->requests[1]['url']);
        self::assertStringContainsString('id_ticket[0]=198251&full=1', $this->requests[2]['url']);
    }

    public function testWrites(): void
    {
        $client = $this->http(
            new JsonMockResponse(['participants' => [['id_participant' => '42']], 'total_added' => 1]),
            new JsonMockResponse(['participants' => [], 'total_deleted' => 1]),
            new JsonMockResponse(['participants' => [], 'total_deleted' => 0]),
        );

        self::assertSame([42], $client->addParticipants([self::participant()]));
        self::assertTrue($client->deleteParticipant('100', '42'));
        self::assertFalse($client->deleteParticipant('100', '42'));

        self::assertSame(['POST', 'DELETE', 'DELETE'], array_column($this->requests, 'method'));
        parse_str($this->requests[0]['body'], $created);
        parse_str($this->requests[1]['body'], $deleted);
        self::assertSame(['CLE-SECRETE', 'ancien-jeton'], [$created['api_key'] ?? null, $created['access_token'] ?? null]);
        self::assertSame(['CLE-SECRETE', 'ancien-jeton'], [$deleted['api_key'] ?? null, $deleted['access_token'] ?? null]);
        self::assertIsString($created['data'] ?? null);
        self::assertSame(
            ['participants' => [['id_evenement' => 100, 'id_billet' => 1001, 'email' => 'jean@example.org', 'nom' => 'DUPONT', 'prenom' => 'Jean', 'notify' => true, 'form' => ['societe' => 'ACME']]], 'return_ticket_url' => false],
            json_decode($created['data'], true),
        );
        self::assertSame('{"participants":[{"id_evenement":100,"id_participant":"42"}]}', $deleted['data'] ?? null);
    }

    public function testBadgeUrlIsReadWithoutModifyingTheParticipant(): void
    {
        $client = $this->http(
            new JsonMockResponse(['id_evenement' => '100', 'id_participant' => '42', 'ticket_url' => 'https://www.weezevent.com/badge.pdf']),
            new JsonMockResponse(['id_participant' => '42', 'ticket_url' => 'http://www.weezevent.com/badge.pdf']),
            new JsonMockResponse([['id_participant' => '42', 'ticket_url' => 'https://www.weezevent.com/badge.pdf']]),
            new JsonMockResponse(['id_participant' => '42']),
            new JsonMockResponse(['id_participant' => '42', 'ticket_url' => 'javascript:alert(1)']),
        );

        self::assertSame('https://www.weezevent.com/badge.pdf', $client->getBadgeUrl('100', '42'));
        self::assertSame('http://www.weezevent.com/badge.pdf', $client->getBadgeUrl('100', '42'));
        self::assertSame('https://www.weezevent.com/badge.pdf', $client->getBadgeUrl('100', '42'));
        self::assertNull($client->getBadgeUrl('100', '42'));
        self::assertNull($client->getBadgeUrl('100', '42'));

        self::assertSame(['GET'], array_values(array_unique(array_column($this->requests, 'method'))));
        self::assertSame('https://api.weezevent.com/v3/evenement/100/participants/42?api_key=CLE-SECRETE&access_token=ancien-jeton&return_ticket_url=1', $this->requests[0]['url']);
    }

    public function testUpdateOnlySendsGivenFields(): void
    {
        $updated = ['participants' => [['id_participant' => '42']], 'total_added' => 1];
        $client = $this->http(
            new JsonMockResponse(['id_participant' => '42', 'email' => 'jean@example.org', 'nom' => 'DUPONT', 'prenom' => 'Jean', 'form' => ['societe' => 'ACME', 'autre' => 'x']]),
            new JsonMockResponse($updated),
            new JsonMockResponse($updated),
            new JsonMockResponse(['participants' => [], 'total_added' => 0]),
        );

        self::assertEquals(new ParticipantDetails('jean@example.org', 'DUPONT', 'Jean', 'ACME', ''), $client->getParticipantDetails('100', '42'));
        self::assertStringContainsString('&loadFormAnswers=1', $this->requests[0]['url']);

        $client->updateParticipant('100', '42', new ParticipantUpdate(email: 'j@example.org', position: 'Staff'), false);
        $client->updateParticipant('100', '42', new ParticipantUpdate(), true);
        self::assertSame(['GET', 'PATCH', 'PATCH'], array_column($this->requests, 'method'));
        self::assertStringContainsString('data={"participants":[{"id_evenement":100,"id_participant":"42","email":"j@example.org","form":{"fonction":"Staff"},"notify":false}]}', $this->requests[1]['body']);
        self::assertStringContainsString('data={"participants":[{"id_evenement":100,"id_participant":"42","notify":true}]}', $this->requests[2]['body']);

        $this->expectException(WeezeventException::class);
        $client->updateParticipant('100', '42', new ParticipantUpdate(), true);
    }

    public function testPartialCreationIsReported(): void
    {
        $this->expectException(WeezeventException::class);
        $this->http(new JsonMockResponse(['participants' => [], 'total_added' => 0]))->addParticipants([self::participant()]);
    }

    public function testExpiredTokenIsRenewedOnce(): void
    {
        $expired = ['error' => ['message' => 'The access token has expired', 'type' => 'Auth_Exception', 'code' => 403, 'reason' => 'access_token_expired']];
        $client = $this->http(
            new JsonMockResponse($expired, ['http_code' => 403]),
            new JsonMockResponse(['accessToken' => 'nouveau-jeton']),
            new JsonMockResponse(['events' => []]),
            new JsonMockResponse(['message' => 'expired', 'code' => 401], ['http_code' => 401]),
        );

        self::assertSame([], $client->getEvents(false));
        self::assertSame('nouveau-jeton', $this->parameters->getToken());
        self::assertSame('https://api.weezevent.com/auth/access_token', $this->requests[1]['url']);
        self::assertStringContainsString('password=MOT-DE-PASSE', $this->requests[1]['body']);
        self::assertStringContainsString('access_token=nouveau-jeton', $this->requests[2]['url']);

        // Un nouveau refus immédiat ne relance pas de connexion : 5 échecs bloquent l'accès 30 minutes.
        try {
            $client->getEvents(false);
            self::fail('Une erreur était attendue.');
        } catch (WeezeventException) {
            self::assertCount(4, $this->requests);
        }
    }

    public function testMissingRightIsNotMistakenForAnInvalidToken(): void
    {
        $client = $this->http(new JsonMockResponse(['message' => 'Forbidden', 'code' => 403], ['http_code' => 403]));

        try {
            $client->getBadgeUrl('100', '42');
            self::fail('Une erreur était attendue.');
        } catch (WeezeventException $e) {
            self::assertStringContainsString('Weezevent refuse cette opération', $e->getMessage());
            self::assertStringContainsString('Forbidden', $e->getMessage());
        }
        // Aucune reconnexion : le jeton reste celui d'avant.
        self::assertCount(1, $this->requests);
        self::assertSame('ancien-jeton', $this->parameters->getToken());
    }

    public function testErrorsNeverRevealSecrets(): void
    {
        $url = 'https://api.weezevent.com/events?api_key=CLE-SECRETE&access_token=ancien-jeton';
        $client = $this->http(
            new MockResponse('', ['error' => 'Timeout pour '.$url]),
            new JsonMockResponse(['error' => ['message' => 'Refus de '.$url, 'code' => 500]], ['http_code' => 500]),
            new MockResponse('<html>panne</html>', ['http_code' => 200]),
            new JsonMockResponse([], ['http_code' => 429]),
            new JsonMockResponse(['error' => ['message' => 'Wrong credentials MOT-DE-PASSE', 'code' => 103]], ['http_code' => 403]),
        );

        $calls = [...array_fill(0, 4, static fn () => $client->getEvents(false)), $client->renewToken(...)];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('Une erreur était attendue.');
            } catch (WeezeventException $e) {
                self::assertNull($e->getPrevious());
                $this->logs .= $e->getMessage();
            }
        }
        foreach (['CLE-SECRETE', 'ancien-jeton', 'MOT-DE-PASSE'] as $secret) {
            self::assertStringNotContainsString($secret, $this->logs);
        }
        self::assertCount(5, $this->requests);
    }
}
