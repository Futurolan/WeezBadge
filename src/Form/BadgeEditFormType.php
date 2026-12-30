<?php

namespace App\Form;

use App\Badge\BadgeEdit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<BadgeEdit> */
final class BadgeEditFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('badge', BadgeDataType::class, ['email_help' => 'Obligatoire'])
            ->add('notify', NotifyType::class, [
                'label' => 'Renvoyer le badge par e-mail',
                'help' => "Weezevent l'envoie à l'adresse ci-dessus après la modification.",
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => BadgeEdit::class]);
    }
}
