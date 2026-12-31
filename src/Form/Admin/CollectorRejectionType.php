<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Dto\CollectorRejectionData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<CollectorRejectionData>
 */
final class CollectorRejectionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reason', TextareaType::class, [
            'label' => 'admin.collector.reason',
            'help' => 'admin.collector.reason_help',
            'empty_data' => '',
            'attr' => ['rows' => 5],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CollectorRejectionData::class]);
    }
}
