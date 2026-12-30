<?php

namespace App\Tests\Badge;

use App\Badge\NameCase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class NameCaseTest extends TestCase
{
    #[TestWith(['jean-pierre', 'Jean-Pierre'])]
    #[TestWith(['  MARIE   ANNE ', 'Marie Anne'])]
    #[TestWith(['éLOÏSE', 'Éloïse'])]
    #[TestWith(["n'golo", "N'Golo"])]
    #[TestWith(['j.p.', 'J.P.'])]
    public function testFirstName(string $entered, string $expected): void
    {
        self::assertSame($expected, NameCase::firstName($entered));
        self::assertSame($expected, NameCase::firstName($expected));
    }

    #[TestWith(['lefèvre', 'LEFÈVRE'])]
    #[TestWith([" de  La\u{A0}Tour ", 'DE LA TOUR'])]
    #[TestWith(["o'brien", "O'BRIEN"])]
    public function testLastName(string $entered, string $expected): void
    {
        self::assertSame($expected, NameCase::lastName($entered));
    }
}
