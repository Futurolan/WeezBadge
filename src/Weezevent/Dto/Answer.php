<?php

namespace App\Weezevent\Dto;

final readonly class Answer
{
    public function __construct(public string $label, public string $value)
    {
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<self>
     */
    public static function listFrom(array $data): array
    {
        return array_map(
            static fn (array $row) => new self(Value::string($row, 'label'), Value::string($row, 'value')),
            Value::rows($data, 'answers'),
        );
    }
}
