<?php

namespace App\Form;

use App\Entity\User;
use App\Security\Level;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<User> */
final class UserFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Nom', 'help' => 'Mis à jour depuis le compte Google à chaque connexion.'])
            ->add('email', EmailType::class, ['label' => 'Adresse e-mail', 'help' => "L'adresse principale du compte Google de cette personne."])
            ->add('level', EnumType::class, [
                'class' => Level::class,
                'label' => 'Rôle',
                'expanded' => true,
                'help' => "Un super admin gère les utilisateurs et le jeton Weezevent. Un admin choisit l'événement par défaut et accède à toutes ses catégories de badges. Un utilisateur n'accède qu'aux catégories choisies par un super admin.",
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class]);
    }
}
