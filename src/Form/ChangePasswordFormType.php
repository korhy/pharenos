<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Type\NewPasswordType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * New password chosen from a reset link (CDC §7.I.E).
 *
 * @extends AbstractType<array{plainPassword: string}>
 */
final class ChangePasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('plainPassword', NewPasswordType::class);
    }
}
