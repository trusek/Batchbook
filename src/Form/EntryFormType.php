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
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Used as the quick entry on the batch page (default name: entry[...]) and for editing an entry in place (name
 * entry_edit[...]).
 * The focus_note option puts autofocus on the note; only one form on a page has it.
 * The with_status option adds the Status field, which only editing has: when adding, the status follows from the
 * date.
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
                'label' => new TranslatableMessage('Date'),
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'Enter a valid date.',
            ]);

        if ($options['with_status']) {
            $builder->add('status', EnumType::class, [
                'label' => new TranslatableMessage('Entry status'),
                'class' => EntryStatus::class,
                'choice_label' => static fn (EntryStatus $status): TranslatableMessage => $status->label(),
                'placeholder' => false,
                'constraints' => [new Callback($this->rejectDoneInFuture(...))],
            ]);
        }

        $builder
            ->add('note', TextareaType::class, [
                'label' => new TranslatableMessage('Note'),
                'attr' => ['rows' => 4, 'autofocus' => $options['focus_note']],
            ]);
    }

    /**
     * On the Status field, because the message suggests changing the status. The entry already has the form
     * data by then.
     */
    private function rejectDoneInFuture(mixed $status, ExecutionContextInterface $context): void
    {
        $root = $context->getRoot();
        $entry = $root instanceof FormInterface ? $root->getData() : null;
        if ($entry instanceof Entry && $entry->isDoneInFuture($this->calendar)) {
            // The object is only for the tool that finds texts to translate; it does not see a plain string here.
            $context->addViolation(new TranslatableMessage('A done entry cannot be dated later than today. If it is a plan, change the status to planned.', domain: 'validators'));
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
