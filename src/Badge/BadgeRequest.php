<?php

namespace App\Badge;

use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire de création d'un badge. */
final class BadgeRequest
{
    #[Assert\NotBlank(message: 'Choisissez une catégorie de badge.')]
    public ?string $ticketId = null;

    #[Assert\Valid]
    public BadgeData $badge;

    public bool $notify = true;

    public function __construct()
    {
        $this->badge = new BadgeData();
    }
}
