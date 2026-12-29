<?php

namespace App\Entity;

use App\Repository\UserRepository;
use App\Security\Level;
use App\Security\TicketAccess;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'user')]
#[ORM\UniqueConstraint(name: 'UNIQ_8D93D649E7927C74', columns: ['email'])]
#[ORM\UniqueConstraint(name: 'uniq_user_google_id', columns: ['google_id'])]
#[UniqueEntity('email', message: 'Un utilisateur a déjà cette adresse.')]
class User implements UserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: "L'adresse e-mail est obligatoire.")]
    #[Assert\Email(message: "L'adresse e-mail est invalide.")]
    #[Assert\Length(max: 180)]
    private string $email = '';

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 180)]
    private string $name = '';

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $givenName = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $familyName = null;

    #[ORM\Column(length: 999, nullable: true)]
    private ?string $pictureUrl = null;

    /** Conservé pour les données existantes ; Google ne le fournit plus toujours. */
    #[ORM\Column(length: 5, nullable: true)]
    private ?string $locale = null;

    /** Identifiant Google stable, enregistré à la première connexion. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $googleId = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [Level::User->value];

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $email = mb_strtolower(trim((string) $email));
        if ($email !== mb_strtolower($this->email)) {
            // Nouvelle adresse : c'est un autre compte Google qui se connectera.
            $this->googleId = null;
        }
        $this->email = $email;
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        return '' !== $this->email ? $this->email : throw new \LogicException('Utilisateur sans adresse e-mail.');
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = trim((string) $name);
    }

    public function getPictureUrl(): ?string
    {
        return $this->pictureUrl;
    }

    public function getGoogleId(): ?string
    {
        return $this->googleId;
    }

    public function linkGoogleAccount(string $googleId, ?string $name, ?string $pictureUrl): void
    {
        $this->googleId = $googleId;
        if (null !== $name && '' !== trim($name)) {
            $this->name = mb_substr(trim($name), 0, 180);
        }
        $this->pictureUrl = null !== $pictureUrl && str_starts_with($pictureUrl, 'https://') && \strlen($pictureUrl) < 1000 ? $pictureUrl : null;
    }

    public function unlinkGoogleAccount(): void
    {
        $this->googleId = null;
    }

    public function getRoles(): array
    {
        return array_values(array_unique([Level::User->value, ...$this->roles]));
    }

    public function getLevel(): Level
    {
        return match (true) {
            \in_array(Level::SuperAdmin->value, $this->roles, true) => Level::SuperAdmin,
            \in_array(Level::Admin->value, $this->roles, true) => Level::Admin,
            default => Level::User,
        };
    }

    /** Les droits par catégorie ne concernent que le niveau « utilisateur ». */
    public function setLevel(Level $level): void
    {
        $this->roles = Level::User === $level
            ? [Level::User->value, ...$this->getTicketRoles()]
            : [$level->value];
    }

    /** @return list<string> */
    public function getTicketRoles(): array
    {
        return array_values(array_filter($this->roles, TicketAccess::isTicketRole(...)));
    }

    /** @param list<TicketAccess> $accesses */
    public function setTicketAccesses(array $accesses): void
    {
        if (Level::User !== $this->getLevel()) {
            throw new \LogicException('Un admin a déjà accès à toutes les catégories.');
        }
        $this->roles = [Level::User->value, ...array_map(static fn (TicketAccess $access) => $access->role(), $accesses)];
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }
}
