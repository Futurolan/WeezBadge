<?php

namespace App\Journal;

use App\Repository\JournalRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Lancée régulièrement par docker/entrypoint.sh. */
#[AsCommand('app:journal:purge', 'Efface les entrées du journal de plus de 12 mois.')]
final readonly class PurgeJournalCommand
{
    public function __construct(private JournalRepository $journal)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->writeln($this->journal->deleteBefore(new \DateTimeImmutable('-12 months')).' entrée(s) effacée(s).');

        return Command::SUCCESS;
    }
}
