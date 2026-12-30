<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Retrouve l'utilisateur WeezBadge qui correspond à un compte Google. */
final readonly class GoogleAccountLinker
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $em,
        #[Autowire(env: 'SUPER_ADMIN_EMAIL')]
        private string $superAdminEmail,
    ) {
    }

    public function link(string $googleId, string $email, bool $emailVerified, ?string $name, ?string $pictureUrl): User
    {
        $email = mb_strtolower(trim($email));
        if ('' === $googleId || '' === $email || !$emailVerified) {
            throw new AccountRefusedException("L'adresse de ce compte Google n'est pas vérifiée.", $email);
        }

        $isSuperAdmin = $this->isMainSuperAdmin($email);
        $user = $this->users->findOneBy(['googleId' => $googleId]) ?? $this->users->findOneBy(['email' => $email]);

        if (null === $user) {
            if (!$isSuperAdmin) {
                throw new AccountRefusedException("Ce compte n'a pas accès à WeezBadge. Demandez à un super admin de l'ajouter.", $email);
            }
            $user = new User();
            $user->setEmail($email);
            $user->setName($name ?? $email);
            $this->em->persist($user);
        } elseif (null !== $user->getGoogleId() && $user->getGoogleId() !== $googleId) {
            // Même adresse, autre compte Google : l'adresse a pu être réattribuée à quelqu'un d'autre.
            throw new AccountRefusedException('Cette adresse est liée à un autre compte Google. Demandez à un super admin de réinitialiser le lien.', $email);
        }

        if ($isSuperAdmin) {
            $user->setLevel(Level::SuperAdmin);
        }
        $user->linkGoogleAccount($googleId, $name, $pictureUrl);
        $this->em->flush();

        return $user;
    }

    /** Le compte SUPER_ADMIN_EMAIL du serveur, recréé à chaque connexion : le supprimer n'aurait aucun effet. */
    public function isMainSuperAdmin(string $email): bool
    {
        return $email === mb_strtolower(trim($this->superAdminEmail));
    }
}
