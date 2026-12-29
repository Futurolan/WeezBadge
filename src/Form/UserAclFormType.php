<?php

namespace App\Form;

use App\Service\CurrentEvent;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;

/** @extends AbstractType<array{tickets: list<string>}> */
final class UserAclFormType extends AbstractType
{
    public function __construct(private readonly CurrentEvent $currentEvent)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('tickets', ChoiceType::class, [
            'label' => 'Accès aux badges',
            'expanded' => true,
            'multiple' => true,
            'choices' => TicketChoices::fromTickets($this->currentEvent->tickets()),
        ]);
    }
}
