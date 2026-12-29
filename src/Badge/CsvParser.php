<?php

namespace App\Badge;

use League\Csv\Reader;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Colonnes attendues : nom, prenom, pseudo, societe, fonction, mail. */
final readonly class CsvParser
{
    public function __construct(private ValidatorInterface $validator)
    {
    }

    public function parse(string $csv): ImportResult
    {
        $reader = Reader::fromString($csv);
        $reader->setDelimiter(substr_count($csv, ';') > substr_count($csv, ',') ? ';' : ',');
        $reader->setEscape('');

        $badges = [];
        $errors = [];
        $line = 0;
        foreach ($reader->getRecords() as $record) {
            ++$line;
            $values = array_map(static fn (mixed $value) => trim((string) $value), array_values($record));
            if ('' === implode('', $values)) {
                continue;
            }

            $badge = new BadgeData();
            [$badge->lastName, $badge->firstName, $badge->nickname, $badge->company, $badge->position, $badge->email]
                = array_pad($values, 6, '');

            $violations = $this->validator->validate($badge);
            if (0 === \count($violations)) {
                $badges[] = $badge;
            } else {
                $errors[] = ['line' => $line, 'content' => implode(', ', $values), 'message' => (string) $violations->get(0)->getMessage()];
            }
        }

        return new ImportResult($badges, $errors);
    }
}
