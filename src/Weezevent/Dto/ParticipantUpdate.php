<?php

namespace App\Weezevent\Dto;

/** Modification partielle : un champ nul n'est pas transmis, donc reste inchangé chez Weezevent. */
final readonly class ParticipantUpdate
{
    public function __construct(
        public ?string $email = null,
        public ?string $lastName = null,
        public ?string $firstName = null,
        public ?string $company = null,
        public ?string $position = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->toArray();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $given = static fn (?string $value) => null !== $value;
        $data = array_filter(['email' => $this->email, 'nom' => $this->lastName, 'prenom' => $this->firstName], $given);
        $form = array_filter(['societe' => $this->company, 'fonction' => $this->position], $given);

        return [] === $form ? $data : [...$data, 'form' => $form];
    }
}
