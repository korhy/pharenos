<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\CheckoutData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Step 3 of a request: the data-wipe confirmation before paying.
 *
 * @extends AbstractType<CheckoutData>
 */
final class CheckoutType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('dataWipeConfirmed', CheckboxType::class, [
            'label' => 'checkout.data_wipe.label',
            'required' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CheckoutData::class]);
    }
}
