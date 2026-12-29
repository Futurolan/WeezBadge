<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'parameter')]
#[ORM\UniqueConstraint(name: 'UNIQ_2A9791105E237E06', columns: ['name'])]
class Parameter
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @param array<string, mixed> $value */
    public function __construct(
        #[ORM\Column(length: 180)]
        private string $name,
        #[ORM\Column(type: Types::JSON)]
        private array $value,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /** @return array<string, mixed> */
    public function getValue(): array
    {
        return $this->value;
    }

    /** @param array<string, mixed> $value */
    public function setValue(array $value): void
    {
        $this->value = $value;
    }
}
