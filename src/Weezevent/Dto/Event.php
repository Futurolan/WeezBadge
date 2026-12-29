<?php

namespace App\Weezevent\Dto;

final readonly class Event
{
    public function __construct(
        public string $id,
        public string $name,
        public int $participants,
        public ?\DateTimeImmutable $start,
        public ?\DateTimeImmutable $end,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $date = \is_array($data['date'] ?? null) ? $data['date'] : [];

        return new self(
            Value::string($data, 'id'),
            Value::string($data, 'name'),
            Value::int($data, 'participants'),
            Value::date($date, 'start'),
            Value::date($date, 'end'),
        );
    }
}
