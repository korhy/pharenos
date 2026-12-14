<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\LocationData;
use App\Dto\SlotData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Step 2 of a request: where to collect, how to reach the requester and when.
 *
 * @extends AbstractType<LocationData>
 */
final class PickupLocationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('street', TextType::class, [
                'label' => 'pickup_location.street',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'address-line1'],
            ])
            ->add('postalCode', TextType::class, [
                'label' => 'pickup_location.postal_code',
                'empty_data' => '',
                'attr' => ['inputmode' => 'numeric', 'maxlength' => 5, 'autocomplete' => 'postal-code'],
            ])
            ->add('city', TextType::class, [
                'label' => 'pickup_location.city',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'address-level2'],
            ])
            ->add('accessInfo', TextType::class, [
                'label' => 'pickup_location.access_info',
                'required' => false,
            ])
            ->add('contactPhone', TelType::class, [
                'label' => 'pickup_location.contact_phone',
                'required' => false,
                'attr' => ['autocomplete' => 'tel'],
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'pickup_location.comment',
                'required' => false,
            ])
            ->add('slots', CollectionType::class, [
                'label' => false,
                'entry_type' => PickupSlotType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'error_bubbling' => false,
                'prototype_data' => new SlotData(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => LocationData::class]);
    }
}
