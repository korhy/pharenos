<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\SlotData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One availability slot row of step 2.
 *
 * @extends AbstractType<SlotData>
 */
final class PickupSlotType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('date', DateType::class, [
                'label' => 'availability_slot.date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'availability_slot.date.not_blank',
            ])
            ->add('startTime', TimeType::class, [
                'label' => 'availability_slot.start_time',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'availability_slot.time.not_blank',
            ])
            ->add('endTime', TimeType::class, [
                'label' => 'availability_slot.end_time',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'availability_slot.time.not_blank',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SlotData::class]);
    }
}
