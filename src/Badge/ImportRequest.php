<?php

namespace App\Badge;

use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire d'import d'une liste. */
final class ImportRequest
{
    #[Assert\NotBlank(message: 'Choisissez une catégorie de badge.')]
    public ?string $ticketId = null;

    #[Assert\NotBlank(message: 'Auriez-vous oublié les données à importer ?')]
    #[Assert\Length(max: 200000, maxMessage: 'La liste est trop longue : importez-la en plusieurs fois.')]
    public ?string $csv = null;

    public bool $notify = true;
}
