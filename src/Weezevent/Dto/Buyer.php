<?php

namespace App\Weezevent\Dto;

final readonly class Buyer
{
    /** @param list<Answer> $answers */
    public function __construct(public string $id, public array $answers)
    {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(Value::string($data, 'id_acheteur'), Answer::listFrom($data));
    }
}
