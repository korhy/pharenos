<?php

declare(strict_types=1);

namespace App\Form\Filter;

use App\Dto\CollectorProfileFilter;
use App\Enum\CollectorStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * GET filter of the collector profile list: `?status=` (empty lists every status).
 *
 * @extends AbstractType<CollectorProfileFilter>
 */
final class CollectorProfileFilterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('status', EnumType::class, [
            'class' => CollectorStatus::class,
            'choice_label' => static fn (CollectorStatus $status): string => $status->label(),
            'label' => 'admin.collector.status',
            'placeholder' => 'admin.collector.filter.all',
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
            'data_class' => CollectorProfileFilter::class,
            'method' => 'GET',
            'csrf_protection' => false,
        ]);
    }
}
