<?php

namespace App\Security;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Unique règle d'accès à une catégorie de badges : voir, créer, importer, télécharger, supprimer.
 *
 * @extends Voter<string, TicketAccess>
 */
final class TicketVoter extends Voter
{
    public const string MANAGE = 'TICKET_MANAGE';

    public function __construct(private readonly AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof TicketAccess;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->decisions->decide($token, [Level::Admin->value])
            || \in_array($subject->role(), $token->getRoleNames(), true);
    }
}
