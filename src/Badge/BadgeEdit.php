<?php

namespace App\Badge;

use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire de modification d'un badge. */
final class BadgeEdit
{
    public bool $notify = false;

    public function __construct(#[Assert\Valid] public BadgeData $badge)
    {
    }
}
