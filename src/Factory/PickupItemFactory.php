<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\PickupItem;
use App\Enum\ItemCondition;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<PickupItem>
 */
final class PickupItemFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return PickupItem::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'pickupRequest' => PickupRequestFactory::new(),
            'deviceCategory' => DeviceCategoryFactory::new(),
            'label' => self::faker()->words(2, true),
            'quantity' => 1,
            'condition' => ItemCondition::Working,
            'unitPriceCents' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::withConstructor()->alwaysForce());
    }
}
