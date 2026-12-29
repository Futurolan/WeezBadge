<?php

namespace App\Badge;

use Symfony\Component\Validator\Constraints as Assert;

final class BadgeData
{
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 100)]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Assert\Length(max: 100)]
    public ?string $firstName = null;

    #[Assert\Length(max: 100)]
    public ?string $nickname = null;

    #[Assert\NotBlank(message: "L'adresse e-mail est obligatoire.")]
    #[Assert\Email(message: "L'adresse e-mail est invalide.")]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\Length(max: 150)]
    public ?string $company = null;

    #[Assert\Length(max: 150)]
    public ?string $position = null;

    /** Même calcul que la version de 2019, pour rester comparable aux anciens journaux. */
    public function hash(string $eventId): string
    {
        $parts = [$eventId, (string) $this->lastName, (string) $this->firstName, (string) $this->email];

        return hash('sha256', implode(',', array_map(static fn (string $part) => strtolower(trim($part)), $parts)));
    }
}
