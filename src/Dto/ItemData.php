<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\DeviceCategory;
use App\Entity\PickupItem;
use App\Enum\ItemCondition;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One device row of step 1.
 */
final class ItemData
{
    #[Assert\NotNull(message: 'pickup_item.category.not_blank')]
    public ?DeviceCategory $category = null;

    #[Assert\NotBlank(message: 'pickup_item.label.not_blank')]
    #[Assert\Length(max: 150, maxMessage: 'pickup_item.label.too_long')]
    public string $label = '';

    #[Assert\NotNull(message: 'pickup_item.quantity.out_of_range')]
    #[Assert\Range(min: 1, max: 20, notInRangeMessage: 'pickup_item.quantity.out_of_range')]
    public ?int $quantity = 1;

    #[Assert\NotNull(message: 'pickup_item.condition.not_blank')]
    public ?ItemCondition $condition = null;

    public static function fromItem(PickupItem $item): self
    {
        $data = new self();
        $data->category = $item->getDeviceCategory();
        $data->label = $item->getLabel();
        $data->quantity = $item->getQuantity();
        $data->condition = $item->getCondition();

        return $data;
    }
}
