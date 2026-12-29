<?php

namespace App\Tests\Badge;

use App\Badge\CsvParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class CsvParserTest extends TestCase
{
    private function parser(): CsvParser
    {
        return new CsvParser(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator());
    }

    /** @return iterable<string, array{string}> */
    public static function lists(): iterable
    {
        yield 'virgules' => ["Dupont,Jean,JD,\"ACME, SA\",Staff,jean@example.org\n"];
        yield 'points-virgules' => ['Dupont;Jean;JD;ACME, SA;Staff;jean@example.org'];
        yield 'Excel : BOM, fins de ligne Windows, lignes vides' => ["\u{FEFF}Dupont;Jean;JD;ACME, SA;Staff;jean@example.org\r\n;;;;;\r\n\r\n"];
        yield 'espaces' => [' Dupont ; Jean ; JD ; ACME, SA ; Staff ; jean@example.org '];
    }

    #[DataProvider('lists')]
    public function testValidLists(string $csv): void
    {
        $result = $this->parser()->parse($csv);
        self::assertSame([], $result->errors);
        self::assertCount(1, $result->badges);
        $badge = $result->badges[0];
        self::assertSame(
            ['Dupont', 'Jean', 'JD', 'ACME, SA', 'Staff', 'jean@example.org'],
            [$badge->lastName, $badge->firstName, $badge->nickname, $badge->company, $badge->position, $badge->email],
        );
    }

    public function testInvalidLinesAreReported(): void
    {
        $result = $this->parser()->parse("nom,prenom,pseudo,societe,fonction,mail\nDupont,Jean\n,Jean,,,,jean@example.org\nRoux,Léa,,,,lea@example.org");
        self::assertCount(1, $result->badges);
        self::assertSame([1, 2, 3], array_column($result->errors, 'line'));
    }
}
