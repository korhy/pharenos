<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\CollectorApplicationData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<CollectorApplicationData>
 */
final class CollectorApplicationType extends AbstractType
{
    public function getParent(): string
    {
        return CollectorSettingsType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('siret', TextType::class, [
                'label' => 'collector_profile.siret',
                'help' => 'collector_profile.siret_help',
                'empty_data' => '',
                'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'off'],
            ])
            ->add('charterAccepted', CheckboxType::class, [
                'label' => 'collector_profile.accept_charter',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CollectorApplicationData::class]);
    }
}
