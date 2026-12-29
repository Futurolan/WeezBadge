<?php

namespace App\Form;

use App\Service\CurrentEvent;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Les catégories de badges que l'utilisateur connecté peut gérer.
 *
 * @extends AbstractType<string>
 */
final class TicketChoiceType extends AbstractType
{
    public function __construct(private readonly CurrentEvent $currentEvent)
    {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'Catégorie de badge',
            'help' => "Obligatoire, détermine le niveau d'accès",
            'placeholder' => 'Choisissez une catégorie',
            'choices' => fn (Options $options) => TicketChoices::fromTickets($this->currentEvent->allowedTickets()),
        ]);
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
