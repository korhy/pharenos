<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ItemData;
use App\Dto\ItemsData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Step 1 of a request: the devices (rows added and removed by the form-collection controller).
 *
 * @extends AbstractType<ItemsData>
 */
final class PickupItemsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('items', CollectionType::class, [
            'label' => false,
            'entry_type' => PickupItemType::class,
            'entry_options' => ['label' => false],
            'allow_add' => true,
            'allow_delete' => true,
            'error_bubbling' => false,
            'prototype_data' => new ItemData(),
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ItemsData::class]);
    }
}
