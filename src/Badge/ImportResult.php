<?php

namespace App\Badge;

final readonly class ImportResult
{
    /**
     * @param list<BadgeData>                                         $badges
     * @param list<array{line: int, content: string, message: string}> $errors
     */
    public function __construct(public array $badges, public array $errors)
    {
    }
}
