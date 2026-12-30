<?php

namespace App\Entity;

use App\Journal\Action;
use App\Repository\JournalRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une action d'un utilisateur. Son nom et son adresse sont recopiés, sans lien vers sa fiche :
 * l'entrée reste lisible après sa suppression.
 */
#[ORM\Entity(repositoryClass: JournalRepository::class)]
#[ORM\Table(name: 'journal')]
#[ORM\Index(name: 'idx_journal_date', columns: ['date'])]
class JournalEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $date;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $actorEmail;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $actorName;

    /** Le badge, l'utilisateur ou le réglage concerné. */
    #[ORM\Column(length: 255)]
    private string $target;

    #[ORM\Column(length: 255)]
    private string $category;

    /** Une information par ligne. */
    #[ORM\Column(type: Types::TEXT)]
    private string $details;

    /** @param list<string> $details */
    public function __construct(
        ?User $actor,
        #[ORM\Column(length: 32)]
        private Action $action,
        string $target = '',
        string $category = '',
        array $details = [],
        #[ORM\Column]
        private bool $failed = false,
    ) {
        $this->date = new \DateTimeImmutable();
        $this->actorEmail = $actor?->getEmail();
        $this->actorName = $actor?->getName();
        $this->target = mb_substr($target, 0, 255);
        $this->category = mb_substr($category, 0, 255);
        $this->details = implode("\n", $details);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getActorEmail(): ?string
    {
        return $this->actorEmail;
    }

    public function getActorName(): ?string
    {
        return $this->actorName;
    }

    public function getAction(): Action
    {
        return $this->action;
    }

    public function getTarget(): string
    {
        return $this->target;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    /** @return list<string> */
    public function getDetails(): array
    {
        return '' === $this->details ? [] : explode("\n", $this->details);
    }

    public function isFailed(): bool
    {
        return $this->failed;
    }
}
