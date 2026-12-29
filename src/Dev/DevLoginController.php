<?php

namespace App\Dev;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\GoogleAuthenticator;
use App\Security\Level;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Connexion sans Google, pour essayer l'application en local. N'existe pas en production. */
#[When('dev')]
final class DevLoginController extends AbstractController
{
    #[Route('/_dev/login/{level}', name: 'dev_login', requirements: ['level' => 'utilisateur|admin|super-admin'], methods: ['GET'], env: 'dev')]
    public function __invoke(string $level, UserRepository $users, EntityManagerInterface $em, Security $security): Response
    {
        $email = $level.'@example.org';
        $user = $users->findOneBy(['email' => $email]);
        if (null === $user) {
            $user = new User();
            $user->setEmail($email);
            $user->setName('Démo '.$level);
            $user->setLevel(match ($level) {
                'admin' => Level::Admin,
                'super-admin' => Level::SuperAdmin,
                default => Level::User,
            });
            $em->persist($user);
            $em->flush();
        }

        return $security->login($user, GoogleAuthenticator::class) ?? $this->redirectToRoute('homePage');
    }
}
