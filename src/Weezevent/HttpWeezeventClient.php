<?php

namespace App\Weezevent;

use App\Service\ParameterService;
use App\Weezevent\Dto\Event;
use App\Weezevent\Dto\EventTickets;
use App\Weezevent\Dto\NewParticipant;
use App\Weezevent\Dto\Participant;
use App\Weezevent\Dto\ParticipantDetails;
use App\Weezevent\Dto\ParticipantUpdate;
use App\Weezevent\Dto\Value;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * API historique et v3 de Weezevent (dépréciées depuis le 30/11/2026, toujours actives).
 *
 * @see https://docapi.weezevent.com/#/weezevent-legacy/home
 */
final class HttpWeezeventClient implements WeezeventClient
{
    /**
     * Weezevent bloque l'accès 30 minutes après 5 connexions refusées :
     * on ne tente donc qu'un renouvellement automatique par période.
     */
    private const int RENEWAL_COOLDOWN = 900;

    public function __construct(
        #[Autowire(service: 'weezevent.http')]
        private readonly HttpClientInterface $http,
        private readonly ParameterService $parameters,
        #[Autowire(service: 'cache.app')]
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'WEEZEVENT_API_KEY')]
        #[\SensitiveParameter]
        private readonly string $apiKey,
        #[Autowire(env: 'WEEZEVENT_USERNAME')]
        #[\SensitiveParameter]
        private readonly string $username,
        #[Autowire(env: 'WEEZEVENT_PASSWORD')]
        #[\SensitiveParameter]
        private readonly string $password,
    ) {
    }

    public function getEvents(bool $includeClosed): array
    {
        $data = $this->call('GET', 'events', [
            'include_closed' => $includeClosed ? 'true' : 'false',
            'include_without_sales' => '1',
        ]);

        return array_map(Event::fromArray(...), Value::rows($data, 'events'));
    }

    public function getEventTickets(string $eventId): ?EventTickets
    {
        $data = $this->call('GET', 'tickets', ['id_event' => [$eventId]]);
        foreach (Value::rows($data, 'events') as $row) {
            $event = EventTickets::fromArray($row);
            if ($event->id === $eventId) {
                return $event;
            }
        }

        return null;
    }

    public function getParticipantsByTicket(string $ticketId): array
    {
        $data = $this->call('GET', 'participant/list', ['id_ticket' => [$ticketId], 'full' => '1']);

        return array_map(Participant::fromArray(...), Value::rows($data, 'participants'));
    }

    public function addParticipants(array $participants): array
    {
        if ([] === $participants) {
            return [];
        }

        $data = $this->call('POST', 'v3/participants', data: [
            'participants' => array_map(static fn (NewParticipant $participant) => $participant->toArray(), $participants),
            'return_ticket_url' => false,
        ]);

        $added = Value::int($data, 'total_added');
        if ($added !== \count($participants)) {
            throw new WeezeventException(\sprintf('Weezevent annonce %d badge(s) créé(s) sur %d demandé(s). Vérifiez la liste avant de recommencer.', $added, \count($participants)));
        }

        $rows = Value::rows($data, 'participants');

        return array_map(
            static fn (int $index) => Value::int($rows[$index] ?? [], 'id_participant') ?: null,
            array_keys($participants),
        );
    }

    public function deleteParticipant(string $eventId, string $participantId): bool
    {
        $data = $this->call('DELETE', 'v3/participants', data: [
            'participants' => [['id_evenement' => (int) $eventId, 'id_participant' => $participantId]],
        ]);

        return 1 === Value::int($data, 'total_deleted');
    }

    public function getParticipantDetails(string $eventId, string $participantId): ParticipantDetails
    {
        return ParticipantDetails::fromArray($this->participant($eventId, $participantId, ['loadFormAnswers' => '1']));
    }

    public function updateParticipant(string $eventId, string $participantId, ParticipantUpdate $update, bool $notify): void
    {
        // PATCH et non POST : un POST effacerait les champs non transmis.
        $data = $this->call('PATCH', 'v3/participants', data: [
            'participants' => [[
                'id_evenement' => (int) $eventId,
                'id_participant' => $participantId,
                ...$update->toArray(),
                // « notify » n'est documenté que pour un ajout : son effet sur un PATCH reste à confirmer en production.
                'notify' => $notify,
            ]],
        ]);

        if ([] === Value::rows($data, 'participants') && 0 === Value::int($data, 'total_added')) {
            throw new WeezeventException("Weezevent n'a pas confirmé la modification.");
        }
    }

    public function getBadgeUrl(string $eventId, string $participantId): ?string
    {
        // Simple lecture : contrairement au PATCH de 2019, elle ne peut pas modifier le participant.
        $participant = $this->participant($eventId, $participantId, ['return_ticket_url' => '1']);
        $url = Value::string($participant, 'ticket_url');
        if (1 === preg_match('#^https?://#i', $url)) {
            return $url;
        }

        // Noms des champs seulement : les valeurs sont des données personnelles.
        $this->logger->error('Lien PDF absent de la réponse Weezevent.', ['fields' => array_keys($participant), 'empty' => '' === $url]);

        return null;
    }

    public function renewToken(): void
    {
        if ('' === $this->apiKey || '' === $this->username || '' === $this->password) {
            throw new WeezeventException('Les accès Weezevent ne sont pas configurés sur le serveur.');
        }

        // Identifiants dans le corps de la requête, jamais dans l'adresse.
        $data = $this->send('POST', 'auth/access_token', ['body' => [
            'username' => $this->username,
            'password' => $this->password,
            'api_key' => $this->apiKey,
        ]]);

        $token = Value::string($data, 'accessToken');
        if ('' === $token) {
            throw new WeezeventException("Weezevent n'a pas renvoyé de jeton.");
        }
        $this->parameters->set(ParameterService::API_TOKEN, $token);
        $this->logger->info('Jeton Weezevent renouvelé.');
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<mixed>
     */
    private function participant(string $eventId, string $participantId, array $query): array
    {
        $data = $this->call('GET', \sprintf('v3/evenement/%s/participants/%s', rawurlencode($eventId), rawurlencode($participantId)), $query);

        return array_is_list($data) && \is_array($data[0] ?? null) ? $data[0] : $data;
    }

    /**
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $data
     *
     * @return array<mixed>
     */
    private function call(string $method, string $path, array $query = [], ?array $data = null): array
    {
        $token = $this->parameters->getToken();
        if ('' === $token) {
            $token = $this->renewAutomatically($token);
        }

        try {
            return $this->callWithToken($token, $method, $path, $query, $data);
        } catch (TokenRejectedException) {
            // Un jeton refusé signifie que rien n'a été traité : l'appel peut être rejoué.
            return $this->callWithToken($this->renewAutomatically($token), $method, $path, $query, $data);
        }
    }

    /**
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $data
     *
     * @return array<mixed>
     */
    private function callWithToken(#[\SensitiveParameter] string $token, string $method, string $path, array $query, ?array $data): array
    {
        $credentials = ['api_key' => $this->apiKey, 'access_token' => $token];
        $options = ['query' => [...$credentials, ...$query]];
        if (null !== $data) {
            // La documentation v3 place les accès dans le corps des écritures ; la version de 2019 les
            // mettait dans l'adresse. Les deux sont envoyés tant qu'aucun n'est confirmé en production.
            $options['body'] = [...$credentials, 'data' => json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)];
        }

        return $this->send($method, $path, $options);
    }

    private function renewAutomatically(#[\SensitiveParameter] string $rejectedToken): string
    {
        // Une autre requête l'a peut-être déjà renouvelé.
        $current = $this->parameters->getToken();
        if ('' !== $current && $current !== $rejectedToken) {
            return $current;
        }

        $cooldown = $this->cache->getItem('weezevent.token_renewal');
        if ($cooldown->isHit()) {
            throw new WeezeventException("Weezevent refuse le jeton d'accès. Un super admin doit le renouveler.");
        }
        $this->cache->save($cooldown->set(true)->expiresAfter(self::RENEWAL_COOLDOWN));

        $this->renewToken();

        return $this->parameters->getToken();
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>
     */
    private function send(string $method, string $path, #[\SensitiveParameter] array $options): array
    {
        try {
            $response = $this->http->request($method, $path, $options);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $e) {
            // Ni le message d'origine ni l'exception ne sont conservés : ils contiennent l'adresse complète.
            $this->logger->error('Weezevent injoignable.', ['method' => $method, 'path' => $path, 'type' => $e::class]);

            throw new WeezeventException('Weezevent ne répond pas. Vérifiez la liste des badges avant de recommencer.');
        }

        $data = json_decode($content, true);
        if ($status >= 200 && $status < 300 && \is_array($data)) {
            return $data;
        }

        $data = \is_array($data) ? $data : [];
        $error = \is_array($data['error'] ?? null) ? $data['error'] : $data;
        $reason = Value::string($error, 'reason');
        $this->logger->error('Erreur Weezevent.', ['method' => $method, 'path' => $path, 'status' => $status, 'code' => Value::int($error, 'code'), 'reason' => $reason]);

        if (429 === $status) {
            throw new WeezeventException("Weezevent a bloqué temporairement l'accès (trop de requêtes). Réessayez dans 30 minutes.");
        }
        // Jeton invalide : 403 sur l'ancienne API, mais 401 sur la v3, où un 403 est un manque de droits.
        $legacyRefusal = !str_starts_with($path, 'v3/') && 403 === $status && 403 === Value::int($error, 'code');
        if (401 === $status || 'access_token_expired' === $reason || $legacyRefusal) {
            throw new TokenRejectedException("Weezevent refuse le jeton d'accès.");
        }

        $message = str_replace(
            array_filter([$this->apiKey, $this->password, $this->parameters->getToken()]),
            '***',
            Value::string($error, 'message'),
        );

        $message = '' === $message ? \sprintf('Erreur Weezevent (code %d).', $status) : 'Weezevent : '.mb_substr($message, 0, 300);
        if (403 === $status && str_starts_with($path, 'v3/')) {
            $message = "Weezevent refuse cette opération (droits du compte, de la clé API ou adresse IP du serveur). ".$message;
        }

        throw new WeezeventException($message);
    }
}
