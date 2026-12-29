<?php

namespace App\Weezevent\Dto;

/** Les catégories de badges d'un événement. */
final readonly class EventTickets
{
    /**
     * @param list<Category> $categories
     * @param list<Ticket>   $uncategorized
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $categories,
        public array $uncategorized = [],
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $categories = [];
        foreach (Value::rows($data, 'categories') as $category) {
            array_push($categories, ...Category::flatten($category));
        }

        return new self(
            Value::string($data, 'id'),
            Value::string($data, 'name'),
            $categories,
            array_map(Ticket::fromArray(...), Value::rows($data, 'tickets')),
        );
    }

    public function findCategory(string $categoryId): ?Category
    {
        return array_find($this->categories, static fn (Category $category) => $category->id === $categoryId);
    }

    public function findTicket(string $ticketId): ?Ticket
    {
        $tickets = array_merge($this->uncategorized, ...array_map(static fn (Category $category) => $category->tickets, $this->categories));

        return array_find($tickets, static fn (Ticket $ticket) => $ticket->id === $ticketId);
    }
}
