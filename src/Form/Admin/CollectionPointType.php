<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\CollectionPoint;
use App\Entity\DeviceCategory;
use App\Enum\CollectionPointType as PointType;
use App\Repository\DeviceCategoryRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Create / edit a collection point. Coordinates are not a field: they come from the geocoder.
 *
 * @extends AbstractType<CollectionPoint>
 */
final class CollectionPointType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'collection_point.name',
                'empty_data' => '',
            ])
            ->add('type', EnumType::class, [
                'label' => 'collection_point.type.label',
                'class' => PointType::class,
                'choice_label' => static fn (PointType $type): string => $type->label(),
                'placeholder' => false,
                // A missing value falls back to the first type rather than writing null.
                'empty_data' => PointType::Dechetterie->value,
            ])
            ->add('street', TextType::class, [
                'label' => 'collection_point.street',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('postalCode', TextType::class, [
                'label' => 'collection_point.postal_code',
                'empty_data' => '',
                'attr' => ['inputmode' => 'numeric', 'maxlength' => 10],
            ])
            ->add('city', TextType::class, [
                'label' => 'collection_point.city',
                'empty_data' => '',
            ])
            ->add('openingHours', TextType::class, [
                'label' => 'collection_point.opening_hours',
                'required' => false,
            ])
            ->add('acceptedCategories', EntityType::class, [
                'label' => 'collection_point.accepted_categories',
                'class' => DeviceCategory::class,
                'multiple' => true,
                'expanded' => true,
                'by_reference' => false,
                'query_builder' => static fn (DeviceCategoryRepository $repository) => $repository
                    ->createQueryBuilder('category')
                    ->orderBy('category.name', 'ASC'),
                'choice_label' => fn (DeviceCategory $category): string => $category->isActive()
                    ? $category->getName()
                    : $this->translator->trans('device_category.choice_label_inactive', ['%name%' => $category->getName()]),
                'choice_translation_domain' => false,
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'collection_point.is_active',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CollectionPoint::class]);
    }
}
