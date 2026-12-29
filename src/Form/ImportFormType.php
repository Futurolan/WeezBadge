<?php

namespace App\Form;

use App\Badge\ImportRequest;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<ImportRequest> */
final class ImportFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('ticketId', TicketChoiceType::class)
            ->add('csv', TextareaType::class, ['label' => 'CSV', 'help' => 'Obligatoire', 'attr' => ['rows' => 10]])
            ->add('notify', NotifyType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ImportRequest::class]);
    }
}
