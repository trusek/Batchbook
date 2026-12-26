<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array{title: ?string, description: ?string, path: ?string}>
 */
final class FeedbackFormType extends AbstractType
{
    public const TITLE_MAX_LENGTH = 200;
    public const DESCRIPTION_MAX_LENGTH = 10000;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => new TranslatableMessage('Title'),
                'attr' => ['maxlength' => self::TITLE_MAX_LENGTH],
                'constraints' => [
                    new Assert\NotBlank(message: 'Enter the report title.', normalizer: 'trim'),
                    new Assert\Length(max: self::TITLE_MAX_LENGTH, maxMessage: 'The title can have at most {{ limit }} characters.'),
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => new TranslatableMessage('Description (optional)'),
                'required' => false,
                'attr' => ['rows' => 5],
                'constraints' => [
                    new Assert\Length(max: self::DESCRIPTION_MAX_LENGTH, maxMessage: 'The description can have at most {{ limit }} characters.'),
                ],
            ])
            ->add('path', HiddenType::class, [
                'constraints' => [
                    new Assert\NotBlank(message: 'The page path is missing.'),
                    // A path within the application (no query, no other domain): it goes into
                    // the issue footer.
                    new Assert\Regex(pattern: '#^/(?!/)[^\s?\#`]*$#', message: 'Invalid page path.'),
                ],
            ]);
    }

    public function getBlockPrefix(): string
    {
        return 'feedback';
    }
}
