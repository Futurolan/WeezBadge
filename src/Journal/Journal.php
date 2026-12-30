<?php

namespace App\Journal;

use App\Entity\JournalEntry;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** Garde la trace des actions. N'y écrire ni jeton, ni clé, ni mot de passe. */
final readonly class Journal
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * Enregistre aussi les changements en attente dans Doctrine : l'action et sa trace vont ensemble.
     *
     * @param list<string> $details une information par ligne
     */
    public function record(?User $actor, Action $action, string $target = '', string $category = '', array $details = [], bool $failed = false): void
    {
        $this->em->persist(new JournalEntry($actor, $action, $target, $category, $details, $failed));
        $this->em->flush();
    }

    public static function change(string $label, string $before, string $after): string
    {
        return \sprintf('%s : %s → %s', $label, '' === $before ? '(vide)' : $before, '' === $after ? '(vide)' : $after);
    }
}
