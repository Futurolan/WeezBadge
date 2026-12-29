<?php

namespace App\Security;

/** Une catégorie de badges d'un événement, telle qu'on la protège. */
final readonly class TicketAccess
{
    public function __construct(public string $eventId, public string $ticketId)
    {
    }

    public function role(): string
    {
        return 'ROLE_'.$this->eventId.'_'.$this->ticketId;
    }

    public static function isTicketRole(string $role): bool
    {
        return 1 === preg_match('/^ROLE_\d+_\d+$/', $role);
    }
}
