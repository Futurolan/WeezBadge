<?php

namespace App\Weezevent\Dto;

final readonly class Category
{
    /** @param list<Ticket> $tickets */
    public function __construct(
        public string $id,
        public string $name,
        public array $tickets,
    ) {
    }

    /**
     * Met à plat une catégorie et ses sous-catégories.
     *
     * @param array<mixed> $data
     *
     * @return list<self>
     */
    public static function flatten(array $data, string $parentName = ''): array
    {
        $name = Value::string($data, 'name');
        if ('' !== $parentName) {
            $name = $parentName.' / '.$name;
        }

        $categories = [new self(
            Value::string($data, 'id'),
            $name,
            array_map(Ticket::fromArray(...), Value::rows($data, 'tickets')),
        )];
        foreach (Value::rows($data, 'categories') as $child) {
            array_push($categories, ...self::flatten($child, $name));
        }

        return $categories;
    }
}
