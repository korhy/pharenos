<?php

declare(strict_types=1);

namespace App\Form\Filter;

use App\Dto\CollectionPointFilter;
use App\Enum\CollectionPointType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * GET filter of the collection point list: `?q=` and `?type=`. An unknown type makes the field
 * invalid and is ignored: the list stays complete and the search still applies.
 *
 * @extends AbstractType<CollectionPointFilter>
 */
final class CollectionPointFilterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('q', SearchType::class, [
                'property_path' => 'query',
                'label' => 'admin.filter.search',
                'required' => false,
            ])
            ->add('type', EnumType::class, [
                'class' => CollectionPointType::class,
                'label' => 'collection_point.type.label',
                'choice_label' => static fn (CollectionPointType $type): string => $type->label(),
                'placeholder' => 'collection_point.filter.all_types',
                'required' => false,
            ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CollectionPointFilter::class,
            'method' => 'GET',
            'csrf_protection' => false,
        ]);
    }
}
