<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\CollectorSettingsData;
use App\Entity\CollectorProfile;
use App\Enum\VehicleType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * City, radius and vehicle: the whole edition form, and the first fields of the application.
 *
 * @extends AbstractType<CollectorSettingsData>
 */
final class CollectorSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('postalCode', TextType::class, [
                'label' => 'collector_profile.postal_code',
                'empty_data' => '',
                'attr' => ['inputmode' => 'numeric', 'maxlength' => 5, 'autocomplete' => 'postal-code'],
            ])
            ->add('city', TextType::class, [
                'label' => 'collector_profile.city',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'address-level2'],
            ])
            ->add('radiusKm', ChoiceType::class, [
                'label' => 'collector_profile.radius',
                'choices' => CollectorProfile::RADII_KM,
                'choice_label' => static fn (int $radius): string => 'collector_profile.radius_km',
                'choice_translation_parameters' => static fn (int $radius): array => ['%radius%' => $radius],
                'choice_value' => static fn (?int $radius): string => (string) $radius,
                'placeholder' => 'collector_profile.choose',
                'invalid_message' => 'collector_profile.radius.invalid',
            ])
            ->add('vehicleType', EnumType::class, [
                'label' => 'collector_profile.vehicle_type',
                'class' => VehicleType::class,
                'choice_label' => static fn (VehicleType $type): string => $type->label(),
                'placeholder' => 'collector_profile.choose',
                'invalid_message' => 'collector_profile.vehicle_type.not_blank',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CollectorSettingsData::class]);
    }
}
