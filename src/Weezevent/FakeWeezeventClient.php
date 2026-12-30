<?php

namespace App\Weezevent;

use App\Weezevent\Dto\Event;
use App\Weezevent\Dto\EventTickets;
use App\Weezevent\Dto\Participant;
use App\Weezevent\Dto\ParticipantDetails;
use App\Weezevent\Dto\ParticipantUpdate;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Faux Weezevent pour le développement et les tests : les données sont
 * inventées et gardées dans un fichier local. Aucun appel réseau.
 */
final class FakeWeezeventClient implements WeezeventClient
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/faux-weezevent-%kernel.environment%.json')]
        private readonly string $file,
    ) {
    }

    public function reset(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    /** Simule une panne : les appels suivants échouent avec ce message. */
    public function failWith(?string $message): void
    {
        $this->save(['failure' => $message] + $this->load());
    }

    public function getEvents(bool $includeClosed): array
    {
        $rows = array_filter($this->load()['events'], static fn (array $event) => $includeClosed || !$event['closed']);

        return array_map(Event::fromArray(...), array_values($rows));
    }

    public function getEventTickets(string $eventId): ?EventTickets
    {
        $state = $this->load();
        if (!isset($state['tickets'][$eventId])) {
            return null;
        }

        $count = static fn (array $ticket) => ['participants' => \count(array_filter(
            $state['participants'],
            static fn (array $participant) => (string) $participant['id_ticket'] === (string) $ticket['id'],
        ))] + $ticket;
        $event = $state['tickets'][$eventId];
        foreach ($event['categories'] as &$category) {
            $category['tickets'] = array_map($count, $category['tickets']);
        }

        return EventTickets::fromArray($event);
    }

    public function getParticipantsByTicket(string $ticketId): array
    {
        $rows = array_filter($this->load()['participants'], static fn (array $participant) => (string) $participant['id_ticket'] === $ticketId);

        return array_map(Participant::fromArray(...), array_values($rows));
    }

    public function addParticipants(array $participants): array
    {
        $state = $this->load();
        $ids = [];
        foreach ($participants as $participant) {
            $ids[] = $id = $state['next']++;
            $state['participants'][] = self::participant($id, $participant->eventId, $participant->ticketId, $participant->firstName, $participant->lastName, [
                'Société' => (string) $participant->company,
                'Fonction' => (string) $participant->position,
            ], email: $participant->email);
        }
        $this->save($state);

        return $ids;
    }

    public function deleteParticipant(string $eventId, string $participantId): bool
    {
        $state = $this->load();
        $before = \count($state['participants']);
        $state['participants'] = array_values(array_filter(
            $state['participants'],
            static fn (array $participant) => (string) $participant['id_participant'] !== $participantId || (string) $participant['id_event'] !== $eventId,
        ));
        $this->save($state);

        return 1 === $before - \count($state['participants']);
    }

    public function getParticipantDetails(string $eventId, string $participantId): ParticipantDetails
    {
        $row = $this->load()['participants'][$this->index($eventId, $participantId)];
        $answers = array_column($row['answers'], 'value', 'label');

        return new ParticipantDetails($row['owner']['email'] ?? '', $row['owner']['last_name'], $row['owner']['first_name'], $answers['Société'] ?? '', $answers['Fonction'] ?? '');
    }

    public function updateParticipant(string $eventId, string $participantId, ParticipantUpdate $update, bool $notify): void
    {
        $state = $this->load();
        $row = &$state['participants'][$this->index($eventId, $participantId)];
        foreach (['email' => $update->email, 'last_name' => $update->lastName, 'first_name' => $update->firstName] as $key => $value) {
            $row['owner'][$key] = $value ?? $row['owner'][$key] ?? '';
        }
        $answers = array_filter(['Société' => $update->company, 'Fonction' => $update->position], static fn (?string $value) => null !== $value)
            + array_column($row['answers'], 'value', 'label');
        $row['answers'] = array_map(static fn (string $label, string $value) => ['label' => $label, 'value' => $value], array_keys($answers), $answers);
        if ($notify) {
            $state['sent'][] = $row['owner']['email'];
        }
        $this->save($state);
    }

    /** @return list<string> les adresses à qui un badge a été renvoyé */
    public function sentTo(): array
    {
        return $this->load()['sent'] ?? [];
    }

    private function index(string $eventId, string $participantId): int
    {
        return array_find_key(
            $this->load()['participants'],
            static fn (array $row) => (string) $row['id_participant'] === $participantId && (string) $row['id_event'] === $eventId,
        ) ?? throw new WeezeventException('Weezevent : participant introuvable.');
    }

    public function getBadgeUrl(string $eventId, string $participantId): string
    {
        $this->load();

        return 'https://www.example.org/faux-badge/'.$participantId.'.pdf';
    }

    public function renewToken(): void
    {
        $this->load();
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        $state = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true, flags: \JSON_THROW_ON_ERROR) : self::initialState();
        if (null !== $state['failure']) {
            throw new WeezeventException($state['failure']);
        }

        return $state;
    }

    /** @param array<string, mixed> $state */
    private function save(array $state): void
    {
        if (!is_dir(\dirname($this->file))) {
            mkdir(\dirname($this->file), 0o777, true);
        }
        file_put_contents($this->file, json_encode($state, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE), \LOCK_EX);
    }

    /**
     * @param array<string, string> $answers
     *
     * @return array<string, mixed>
     */
    private static function participant(int $id, int $eventId, int $ticketId, string $firstName, string $lastName, array $answers = [], ?string $team = null, ?string $email = null): array
    {
        return [
            'id_participant' => $id,
            'id_event' => $eventId,
            'id_ticket' => (string) $ticketId,
            'create_date' => '2026-12-01 10:00:00',
            'owner' => ['first_name' => $firstName, 'last_name' => $lastName, 'email' => $email ?? 'participant-'.$id.'@example.org'],
            'answers' => array_map(static fn (string $label, string $value) => ['label' => $label, 'value' => $value], array_keys($answers), $answers),
            'buyer' => null === $team ? null : ['id_acheteur' => abs(crc32($team)), 'answers' => [['label' => "Dénomination de l'équipe", 'value' => $team]]],
        ];
    }

    /** @return array<string, mixed> */
    private static function initialState(): array
    {
        $ticket = static fn (int $id, string $name, int $quota = 0, int $group = 0) => ['id' => (string) $id, 'name' => $name, 'quota' => $quota, 'group_size' => $group];

        return [
            'failure' => null,
            'next' => 9000,
            'events' => [
                ['id' => 100, 'name' => 'LAN DE DÉMONSTRATION', 'participants' => 6, 'closed' => false, 'date' => ['start' => '2027-03-26 10:00:00', 'end' => '2027-03-28 18:00:00']],
                ['id' => 200, 'name' => 'SOIRÉE PASSÉE', 'participants' => 1, 'closed' => true, 'date' => ['start' => '2025-10-10 20:00:00', 'end' => '']],
            ],
            'tickets' => [
                '100' => ['id' => 100, 'name' => 'LAN DE DÉMONSTRATION', 'tickets' => [], 'categories' => [
                    ['id' => '10', 'name' => 'Badges', 'tickets' => [
                        $ticket(1001, 'STAFF', 50),
                        $ticket(1002, 'PRESSE'),
                        $ticket(1003, 'EXPOSANTS', 20),
                    ]],
                    ['id' => '11', 'name' => 'Tournois', 'tickets' => [$ticket(1101, 'ÉQUIPES CS2', 16, 5)]],
                ]],
                '200' => ['id' => 200, 'name' => 'SOIRÉE PASSÉE', 'tickets' => [], 'categories' => [
                    ['id' => '20', 'name' => 'Badges', 'tickets' => [$ticket(2001, 'STAFF')]],
                ]],
            ],
            'participants' => [
                self::participant(5001, 100, 1001, 'Alice', 'Martin', ['Prénom' => 'Alice', 'Société' => 'Association Démo', 'Fonction' => 'Accueil']),
                self::participant(5002, 100, 1001, 'Bruno', 'Petit', ['Société' => 'Association Démo']),
                self::participant(5003, 100, 1002, 'Chloé', 'Durand', ['Société' => 'Gazette Démo', 'Fonction' => 'Journaliste']),
                self::participant(5004, 100, 1101, 'David', 'Leroy', [], 'Les Pixels'),
                self::participant(5005, 100, 1101, 'Emma', 'Moreau', [], 'Les Pixels'),
                self::participant(5006, 100, 1101, 'Farid', 'Benali', [], 'Octets Libres'),
                self::participant(6001, 200, 2001, 'Gaëlle', 'Ancien'),
            ],
        ];
    }
}
