<?php

namespace App\Form;

use App\Badge\BadgeData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<BadgeData> */
final class BadgeDataType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['label' => 'Prénom', 'help' => 'Obligatoire', 'attr' => ['data-name-case' => 'first']])
            ->add('lastName', TextType::class, ['label' => 'Nom', 'help' => 'Obligatoire', 'attr' => ['data-name-case' => 'last']])
            ->add('nickname', TextType::class, ['label' => 'Pseudonyme', 'help' => 'Optionnel', 'required' => false])
            ->add('email', EmailType::class, ['label' => 'Adresse e-mail', 'help' => $options['email_help']])
            ->add('company', TextType::class, ['label' => 'Société', 'help' => 'Optionnel, mais recommandé', 'required' => false])
            ->add('position', TextType::class, ['label' => 'Fonction', 'help' => 'Optionnel', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => BadgeData::class, 'label' => false, 'email_help' => 'Obligatoire, le badge sera envoyé à cette adresse']);
    }
}
