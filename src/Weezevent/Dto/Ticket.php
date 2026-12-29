<?php

namespace App\Weezevent\Dto;

final readonly class Ticket
{
    public function __construct(
        public string $id,
        public string $name,
        public int $participants,
        public int $quota,
        public int $groupSize,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Value::string($data, 'id'),
            Value::string($data, 'name'),
            Value::int($data, 'participants'),
            Value::int($data, 'quota') ?: Value::int($data, 'quotas'),
            Value::int($data, 'group_size'),
        );
    }

    public function isTeam(): bool
    {
        return $this->groupSize > 0;
    }
}
