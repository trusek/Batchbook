<?php

namespace App\Form;

use App\Entity\Batch;
use App\Entity\BatchType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * @extends AbstractType<Batch>
 */
final class BatchFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => new TranslatableMessage('Name'),
            ])
            ->add('type', EnumType::class, [
                'label' => new TranslatableMessage('Type'),
                'class' => BatchType::class,
                'choice_label' => static fn (BatchType $type): TranslatableMessage => $type->label(),
                'placeholder' => false,
            ])
            ->add('startDate', DateType::class, [
                'label' => new TranslatableMessage('Start date'),
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('description', TextareaType::class, [
                'label' => new TranslatableMessage('Description'),
                'required' => false,
                'attr' => ['rows' => 4],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Batch::class,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'batch';
    }
}
