<?php

namespace App\Form;

use App\Entity\Entry;
use App\Entity\EntryStatus;
use App\Time\Calendar;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Używany jako szybki wpis na stronie nastawu
 * (nazwa domyślna: entry[...]) i jako edycja wpisu w miejscu (nazwa entry_edit[...]).
 * Opcja focus_note daje autofocus w notatce; na stronie ma go tylko jeden formularz.
 * Opcja with_status dodaje pole Status, które ma tylko edycja: przy dodawaniu status wynika z daty.
 *
 * @extends AbstractType<Entry>
 */
final class EntryFormType extends AbstractType
{
    public function __construct(private readonly Calendar $calendar)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('occurredAt', DateType::class, [
                'label' => 'Data',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'Podaj poprawną datę.',
            ]);

        if ($options['with_status']) {
            $builder->add('status', EnumType::class, [
                'label' => 'Status wpisu',
                'class' => EntryStatus::class,
                'choice_label' => static fn (EntryStatus $status): string => $status->label(),
                'placeholder' => false,
                'constraints' => [new Callback($this->rejectDoneInFuture(...))],
            ]);
        }

        $builder
            ->add('note', TextareaType::class, [
                'label' => 'Notatka',
                'attr' => ['rows' => 4, 'autofocus' => $options['focus_note']],
            ]);
    }

    /**
     * Przy polu Status, bo komunikat podpowiada zmianę statusu. Wpis ma już wtedy dane z formularza.
     */
    private function rejectDoneInFuture(mixed $status, ExecutionContextInterface $context): void
    {
        $root = $context->getRoot();
        $entry = $root instanceof FormInterface ? $root->getData() : null;
        if ($entry instanceof Entry && $entry->isDoneInFuture($this->calendar)) {
            $context->addViolation('Wpis zrobiony nie może mieć daty późniejszej niż dziś. Jeśli to plan, zmień status na zaplanowany.');
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Entry::class,
            'focus_note' => true,
            'with_status' => false,
        ]);
        $resolver->setAllowedTypes('focus_note', 'bool');
        $resolver->setAllowedTypes('with_status', 'bool');
    }

    public function getBlockPrefix(): string
    {
        return 'entry';
    }
}
