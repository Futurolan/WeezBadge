<?php

namespace App\Weezevent\Dto;

final readonly class Participant
{
    /** @param list<Answer> $answers */
    public function __construct(
        public string $id,
        public string $eventId,
        public string $ticketId,
        public string $firstName,
        public string $lastName,
        public string $email,
        public ?\DateTimeImmutable $createdAt,
        public array $answers,
        public ?Buyer $buyer,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $owner = \is_array($data['owner'] ?? null) ? $data['owner'] : [];
        $buyer = $data['buyer'] ?? null;

        return new self(
            Value::string($data, 'id_participant'),
            Value::string($data, 'id_event'),
            Value::string($data, 'id_ticket'),
            Value::string($owner, 'first_name'),
            Value::string($owner, 'last_name'),
            Value::string($owner, 'email'),
            Value::date($data, 'create_date'),
            Answer::listFrom($data),
            \is_array($buyer) && [] !== $buyer ? Buyer::fromArray($buyer) : null,
        );
    }

    /**
     * Les réponses du formulaire, sans celles qui répètent le nom ou le prénom.
     *
     * @return list<Answer>
     */
    public function extraAnswers(): array
    {
        $known = [mb_strtolower($this->firstName), mb_strtolower($this->lastName)];

        return array_values(array_filter(
            $this->answers,
            static fn (Answer $answer) => '' !== $answer->value && !\in_array(mb_strtolower($answer->value), $known, true),
        ));
    }
}
