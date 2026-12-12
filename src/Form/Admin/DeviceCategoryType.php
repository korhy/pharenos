<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\DeviceCategory;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Create / edit a device category. Constraints live on DeviceCategory.
 *
 * @extends AbstractType<DeviceCategory>
 */
final class DeviceCategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'device_category.name',
                // An empty field stays '' (not null) so NotBlank reports it, the string setter never gets null.
                'empty_data' => '',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'device_category.description',
                'required' => false,
            ])
            ->add('priceCents', MoneyType::class, [
                'label' => 'device_category.price',
                'currency' => 'EUR',
                'divisor' => 100,
                'input' => 'integer',
                'html5' => false,
                'help' => 'device_category.price_help',
                'attr' => ['inputmode' => 'decimal'],
            ])
            ->add('isBulky', CheckboxType::class, [
                'label' => 'device_category.is_bulky',
                'required' => false,
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'device_category.is_active',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DeviceCategory::class]);
    }
}
