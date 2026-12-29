<?php

namespace App\Weezevent\Dto;

final readonly class NewParticipant
{
    public function __construct(
        public int $eventId,
        public int $ticketId,
        public string $email,
        public string $lastName,
        public string $firstName,
        public ?string $company,
        public ?string $position,
        public bool $notify,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $form = array_filter(
            ['societe' => $this->company, 'fonction' => $this->position],
            static fn (?string $value) => null !== $value && '' !== $value,
        );

        $data = [
            'id_evenement' => $this->eventId,
            'id_billet' => $this->ticketId,
            'email' => $this->email,
            'nom' => $this->lastName,
            'prenom' => $this->firstName,
            'notify' => $this->notify,
        ];

        return [] === $form ? $data : [...$data, 'form' => $form];
    }
}
