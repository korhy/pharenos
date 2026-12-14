<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ItemData;
use App\Entity\DeviceCategory;
use App\Enum\ItemCondition;
use App\Repository\DeviceCategoryRepository;
use App\Twig\MoneyExtension;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One device row of step 1. Only active categories are offered, with their price.
 *
 * @extends AbstractType<ItemData>
 */
final class PickupItemType extends AbstractType
{
    public function __construct(
        private readonly MoneyExtension $money,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('category', EntityType::class, [
                'label' => 'pickup_item.category',
                'class' => DeviceCategory::class,
                'query_builder' => static fn (DeviceCategoryRepository $repository) => $repository
                    ->createQueryBuilder('category')
                    ->andWhere('category.isActive = true')
                    ->orderBy('category.name', 'ASC'),
                'choice_label' => fn (DeviceCategory $category): string => \sprintf('%s — %s', $category->getName(), $this->money->formatCents($category->getPriceCents() ?? 0)),
                'choice_translation_domain' => false,
                'placeholder' => 'pickup_item.category.placeholder',
                'invalid_message' => 'pickup_item.category.not_blank',
            ])
            ->add('label', TextType::class, [
                'label' => 'pickup_item.label',
                'empty_data' => '',
            ])
            ->add('quantity', IntegerType::class, [
                'label' => 'pickup_item.quantity',
                'attr' => ['min' => 1, 'max' => 20, 'inputmode' => 'numeric'],
                'invalid_message' => 'pickup_item.quantity.out_of_range',
            ])
            ->add('condition', EnumType::class, [
                'label' => 'pickup_item.condition',
                'class' => ItemCondition::class,
                'choice_label' => static fn (ItemCondition $condition): string => $condition->label(),
                'placeholder' => 'pickup_item.condition.placeholder',
                'invalid_message' => 'pickup_item.condition.not_blank',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ItemData::class]);
    }
}
