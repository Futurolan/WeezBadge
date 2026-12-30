<?php

namespace App\Weezevent\Dto;

/** Ce qu'on peut modifier sur un participant, tel que Weezevent le connaît. */
final readonly class ParticipantDetails
{
    public function __construct(
        public string $email,
        public string $lastName,
        public string $firstName,
        public string $company,
        public string $position,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $form = \is_array($data['form'] ?? null) ? $data['form'] : [];

        return new self(
            Value::string($data, 'email'),
            Value::string($data, 'nom'),
            Value::string($data, 'prenom'),
            Value::string($form, 'societe'),
            Value::string($form, 'fonction'),
        );
    }
}
