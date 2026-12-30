<?php

namespace App\Security;

use Symfony\Component\Security\Core\Exception\AuthenticationException;

/** Compte Google valide, mais non autorisé dans WeezBadge. */
final class AccountRefusedException extends AuthenticationException
{
    public function __construct(string $message = '', public readonly string $email = '')
    {
        parent::__construct($message);
    }

    public function getMessageKey(): string
    {
        return $this->getMessage();
    }
}
