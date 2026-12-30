<?php

namespace App\Weezevent;

use App\Weezevent\Dto\Event;
use App\Weezevent\Dto\EventTickets;
use App\Weezevent\Dto\NewParticipant;
use App\Weezevent\Dto\Participant;
use App\Weezevent\Dto\ParticipantDetails;
use App\Weezevent\Dto\ParticipantUpdate;

/**
 * Seul point de contact avec Weezevent.
 *
 * L'API utilisée est dépréciée : le passage à la suivante ne doit demander
 * qu'une nouvelle implémentation de cette interface.
 */
interface WeezeventClient
{
    /**
     * @return list<Event>
     *
     * @throws WeezeventException
     */
    public function getEvents(bool $includeClosed): array;

    /** @throws WeezeventException */
    public function getEventTickets(string $eventId): ?EventTickets;

    /**
     * @return list<Participant>
     *
     * @throws WeezeventException
     */
    public function getParticipantsByTicket(string $ticketId): array;

    /**
     * Ajoute tous les participants, ou aucun en cas d'erreur.
     *
     * @param list<NewParticipant> $participants
     *
     * @return list<int|null> l'identifiant de chaque participant créé, dans l'ordre reçu
     *
     * @throws WeezeventException
     */
    public function addParticipants(array $participants): array;

    /**
     * @return bool faux si Weezevent n'a rien supprimé
     *
     * @throws WeezeventException
     */
    public function deleteParticipant(string $eventId, string $participantId): bool;

    /** @throws WeezeventException */
    public function getParticipantDetails(string $eventId, string $participantId): ParticipantDetails;

    /**
     * Ne modifie que les champs fournis. Avec $notify, Weezevent envoie le badge par e-mail au participant.
     *
     * @throws WeezeventException
     */
    public function updateParticipant(string $eventId, string $participantId, ParticipantUpdate $update, bool $notify): void;

    /** @throws WeezeventException */
    public function getBadgeUrl(string $eventId, string $participantId): ?string;

    /**
     * Demande un nouveau jeton d'accès et l'enregistre.
     *
     * @throws WeezeventException
     */
    public function renewToken(): void;
}
