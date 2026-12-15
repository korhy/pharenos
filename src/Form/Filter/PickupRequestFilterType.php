<?php

declare(strict_types=1);

namespace App\Form\Filter;

use App\Dto\PickupRequestFilter;
use App\Entity\DeviceCategory;
use App\Entity\User;
use App\Enum\PickupStatus;
use App\Repository\DeviceCategoryRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * GET filter of « Mes demandes »: `?status=`, `?from=`, `?to=`, `?category=`. An invalid value makes
 * its field invalid; the controller then leaves that filter out.
 *
 * @extends AbstractType<PickupRequestFilter>
 */
final class PickupRequestFilterType extends AbstractType
{
    public function __construct(private readonly DeviceCategoryRepository $categories)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var User $requester */
        $requester = $options['requester'];

        $builder
            ->add('status', EnumType::class, [
                'class' => PickupStatus::class,
                'label' => 'my_requests.filter.status',
                'choice_label' => static fn (PickupStatus $status): string => $status->label(),
                'placeholder' => 'my_requests.filter.all_statuses',
                'required' => false,
            ])
            ->add('from', DateType::class, [
                'property_path' => 'createdFrom',
                'label' => 'my_requests.filter.from',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'invalid_message' => 'my_requests.filter.date_invalid',
            ])
            ->add('to', DateType::class, [
                'property_path' => 'createdTo',
                'label' => 'my_requests.filter.to',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'invalid_message' => 'my_requests.filter.date_invalid',
            ])
            ->add('category', EntityType::class, [
                'class' => DeviceCategory::class,
                'choices' => $this->categories->findUsedByRequester($requester),
                'choice_label' => 'name',
                'label' => 'my_requests.filter.category',
                'placeholder' => 'my_requests.filter.all_categories',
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
            'data_class' => PickupRequestFilter::class,
            'method' => 'GET',
            'csrf_protection' => false,
            // `page` travels in the same query string.
            'allow_extra_fields' => true,
        ]);
        $resolver->setRequired('requester');
        $resolver->setAllowedTypes('requester', User::class);
    }
}
