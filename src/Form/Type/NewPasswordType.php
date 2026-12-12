<?php

declare(strict_types=1);

namespace App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A new password typed twice, with the CDC rules (§7.I.C): 12 characters minimum and not found in
 * a known data breach. Used by sign-up and password reset so the rules live in one place.
 *
 * @extends AbstractType<string|null>
 */
final class NewPasswordType extends AbstractType
{
    public const int MIN_LENGTH = 12;

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'type' => PasswordType::class,
            'mapped' => false,
            'invalid_message' => 'user.password.mismatch',
            // Show the mismatch and length errors under the first field, linked by aria-describedby.
            'error_mapping' => ['.' => 'first'],
            'first_options' => [
                'label' => 'user.password.label',
                'help' => 'user.password.help',
                'help_translation_parameters' => ['%min%' => self::MIN_LENGTH],
                'attr' => ['autocomplete' => 'new-password', 'minlength' => self::MIN_LENGTH],
            ],
            'second_options' => [
                'label' => 'user.password.confirm_label',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'constraints' => [
                new Assert\NotBlank(message: 'user.password.not_blank'),
                new Assert\Length(min: self::MIN_LENGTH, max: 4096, minMessage: 'user.password.too_short'),
                new Assert\NotCompromisedPassword(message: 'user.password.compromised'),
            ],
        ]);
    }

    public function getParent(): string
    {
        return RepeatedType::class;
    }
}
