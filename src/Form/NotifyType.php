<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<bool> */
final class NotifyType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'Notification',
            'required' => false,
            'help' => "Weezevent envoie le billet à l'adresse e-mail du destinataire.",
        ]);
    }

    public function getParent(): string
    {
        return CheckboxType::class;
    }
}
