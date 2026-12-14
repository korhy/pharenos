<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\AvailabilitySlot;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<AvailabilitySlot>
 */
final class AvailabilitySlotFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return AvailabilitySlot::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        $start = \DateTimeImmutable::createFromMutable(self::faker()->dateTimeBetween('+1 day', '+20 days'))->setTime(9, 0);

        return [
            'pickupRequest' => PickupRequestFactory::new(),
            'startAt' => $start,
            'endAt' => $start->modify('+3 hours'),
            'isSelected' => false,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::withConstructor()->alwaysForce());
    }
}
