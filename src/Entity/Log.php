<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Qui a créé et supprimé chaque badge. */
#[ORM\Entity]
#[ORM\Table(name: 'log')]
#[ORM\UniqueConstraint(name: 'UNIQ_8F3F68C536802B0F', columns: ['participantid'])]
class Log
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'created_id')]
    private int $createdId;

    #[ORM\Column(length: 180)]
    private string $createdEmail;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $createdName;

    #[ORM\Column]
    private \DateTimeImmutable $createdDate;

    #[ORM\Column(name: 'deleted_id', nullable: true)]
    private ?int $deletedId = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $deletedEmail = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $deletedName = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedDate = null;

    public function __construct(
        User $author,
        #[ORM\Column(name: 'event_id')]
        private int $eventId,
        #[ORM\Column(name: 'ticket_id')]
        private int $ticketId,
        #[ORM\Column(name: 'participantid')]
        private int $participantId,
        #[ORM\Column(length: 64, nullable: true)]
        private ?string $hash = null,
    ) {
        $this->createdId = (int) $author->getId();
        $this->createdEmail = $author->getEmail();
        $this->createdName = $author->getName();
        $this->createdDate = new \DateTimeImmutable();
    }

    public function markDeleted(User $author): void
    {
        $this->deletedId = (int) $author->getId();
        $this->deletedEmail = $author->getEmail();
        $this->deletedName = $author->getName();
        $this->deletedDate = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedId(): int
    {
        return $this->createdId;
    }

    public function getCreatedEmail(): string
    {
        return $this->createdEmail;
    }

    public function getCreatedName(): ?string
    {
        return $this->createdName;
    }

    public function getCreatedDate(): \DateTimeImmutable
    {
        return $this->createdDate;
    }

    public function getDeletedId(): ?int
    {
        return $this->deletedId;
    }

    public function getDeletedEmail(): ?string
    {
        return $this->deletedEmail;
    }

    public function getDeletedName(): ?string
    {
        return $this->deletedName;
    }

    public function getDeletedDate(): ?\DateTimeImmutable
    {
        return $this->deletedDate;
    }

    public function getEventId(): int
    {
        return $this->eventId;
    }

    public function getTicketId(): int
    {
        return $this->ticketId;
    }

    public function getParticipantId(): int
    {
        return $this->participantId;
    }

    public function getHash(): ?string
    {
        return $this->hash;
    }
}
