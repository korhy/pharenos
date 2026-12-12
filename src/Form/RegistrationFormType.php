<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use App\Form\Type\NewPasswordType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Sign-up form (CDC §7.I.C). Field constraints live on User; the password and the terms
 * acceptance are unmapped, so their constraints live here.
 *
 * @extends AbstractType<User>
 */
final class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'user.first_name',
                'attr' => ['autocomplete' => 'given-name'],
                // An empty field stays '' (not null) so NotBlank reports it, the string setter never gets null.
                'empty_data' => '',
            ])
            ->add('lastName', TextType::class, [
                'label' => 'user.last_name',
                'attr' => ['autocomplete' => 'family-name'],
                // An empty field stays '' (not null) so NotBlank reports it, the string setter never gets null.
                'empty_data' => '',
            ])
            ->add('email', EmailType::class, [
                'label' => 'user.email.label',
                'attr' => ['autocomplete' => 'email'],
                // An empty field stays '' (not null) so NotBlank reports it, the string setter never gets null.
                'empty_data' => '',
            ])
            ->add('plainPassword', NewPasswordType::class)
            ->add('agreeTerms', CheckboxType::class, [
                'label' => 'registration.agree_terms',
                'mapped' => false,
                'constraints' => [
                    new Assert\IsTrue(message: 'registration.agree_terms_required'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
