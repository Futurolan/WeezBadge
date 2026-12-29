<?php

namespace App\Form;

use App\Badge\BadgeRequest;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<BadgeRequest> */
final class BadgeFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('ticketId', TicketChoiceType::class)
            ->add('badge', BadgeDataType::class)
            ->add('notify', NotifyType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => BadgeRequest::class]);
    }
}
