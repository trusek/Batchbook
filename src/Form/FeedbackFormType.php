<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formularz „Zgłoś uwagę” (feedback[...]): tytuł (wymagany), opis (opcjonalny) i ukryta ścieżka strony,
 * z której otwarto dialog (bez zapytania). Dane: tablica title / description / path.
 *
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
                'label' => 'Tytuł',
                'attr' => ['maxlength' => self::TITLE_MAX_LENGTH],
                'constraints' => [
                    new Assert\NotBlank(message: 'Wpisz tytuł zgłoszenia.', normalizer: 'trim'),
                    new Assert\Length(max: self::TITLE_MAX_LENGTH, maxMessage: 'Tytuł może mieć najwyżej {{ limit }} znaków.'),
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Opis (opcjonalnie)',
                'required' => false,
                'attr' => ['rows' => 5],
                'constraints' => [
                    new Assert\Length(max: self::DESCRIPTION_MAX_LENGTH, maxMessage: 'Opis może mieć najwyżej {{ limit }} znaków.'),
                ],
            ])
            ->add('path', HiddenType::class, [
                'constraints' => [
                    new Assert\NotBlank(message: 'Brak ścieżki strony.'),
                    // Ścieżka w aplikacji (bez zapytania, bez innej domeny): trafia do stopki issue.
                    new Assert\Regex(pattern: '#^/(?!/)[^\s?\#`]*$#', message: 'Nieprawidłowa ścieżka strony.'),
                ],
            ]);
    }

    public function getBlockPrefix(): string
    {
        return 'feedback';
    }
}
