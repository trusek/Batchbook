<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * @extends AbstractType<array{password: ?string}>
 */
final class LoginFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('password', PasswordType::class, [
            'label' => new TranslatableMessage('Password'),
            'attr' => ['autocomplete' => 'current-password', 'autofocus' => true],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'login';
    }
}
