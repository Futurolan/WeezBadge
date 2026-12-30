<?php

namespace App\Badge;

use App\Weezevent\Dto\ParticipantDetails;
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

    /** Relit un participant existant, y compris le pseudonyme rangé avec le prénom. */
    public static function fromParticipant(ParticipantDetails $participant): self
    {
        $badge = new self();
        $badge->lastName = $participant->lastName;
        $badge->firstName = $participant->firstName;
        if (1 === preg_match('/^(.+) «(.+)»$/u', $participant->firstName, $parts)) {
            [, $badge->firstName, $badge->nickname] = $parts;
        }
        $badge->email = $participant->email;
        $badge->company = $participant->company;
        $badge->position = $participant->position;

        return $badge;
    }

    /** Un nom ou un prénom identique à $before n'a pas été touché : il garde sa casse. */
    public function withNormalizedNames(?self $before = null): self
    {
        $badge = clone $this;
        if (null === $before || $before->lastName !== $this->lastName) {
            $badge->lastName = NameCase::lastName((string) $this->lastName);
        }
        if (null === $before || $before->firstName !== $this->firstName) {
            $badge->firstName = NameCase::firstName((string) $this->firstName);
        }

        return $badge;
    }

    public function firstNameWithNickname(): string
    {
        return $this->firstName.(null === $this->nickname || '' === $this->nickname ? '' : ' «'.$this->nickname.'»');
    }

    /** Même calcul que la version de 2019, pour rester comparable aux anciens journaux. */
    public function hash(string $eventId): string
    {
        $parts = [$eventId, (string) $this->lastName, (string) $this->firstName, (string) $this->email];

        return hash('sha256', implode(',', array_map(static fn (string $part) => strtolower(trim($part)), $parts)));
    }
}
