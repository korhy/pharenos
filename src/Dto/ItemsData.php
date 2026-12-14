<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\PickupRequest;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Step 1: from 1 to 10 devices.
 */
final class ItemsData
{
    /** @var list<ItemData> */
    #[Assert\Count(min: 1, max: 10, minMessage: 'pickup_items.count.too_few', maxMessage: 'pickup_items.count.too_many')]
    #[Assert\Valid]
    public array $items = [];

    /** One empty row, as shown on a new request. */
    public static function blank(): self
    {
        $data = new self();
        $data->items = [new ItemData()];

        return $data;
    }

    public static function fromRequest(PickupRequest $request): self
    {
        $data = new self();
        foreach ($request->getItems() as $item) {
            $data->items[] = ItemData::fromItem($item);
        }

        return $data;
    }
}
