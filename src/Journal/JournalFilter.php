<?php

namespace App\Journal;

use Symfony\Component\HttpFoundation\Request;

/** Les critères de la page « Journal », lus dans l'adresse. Un critère invalide est ignoré. */
final readonly class JournalFilter
{
    public function __construct(
        public string $actor = '',
        public ?Action $action = null,
        public string $text = '',
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $value = static function (string $key) use ($request): string {
            $value = $request->query->all()[$key] ?? '';

            return \is_string($value) ? trim($value) : '';
        };

        return new self($value('actor'), Action::tryFrom($value('action')), $value('text'), self::date($value('from')), self::date($value('to')));
    }

    /** @return array<string, string> pour les liens d'une page à l'autre */
    public function toQuery(): array
    {
        return array_filter([
            'actor' => $this->actor,
            'action' => $this->action->value ?? '',
            'text' => $this->text,
            'from' => $this->from?->format('Y-m-d') ?? '',
            'to' => $this->to?->format('Y-m-d') ?? '',
        ], static fn (string $value) => '' !== $value);
    }

    private static function date(string $value): ?\DateTimeImmutable
    {
        $date = 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

        return false === $date ? null : $date;
    }
}
