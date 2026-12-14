<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\PickupRequest;
use App\Enum\PickupStatus;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * A located draft by default. Attributes use the entity property names (coordinates are DECIMAL
 * strings); `status` and `reference` are forced since the application never sets them directly.
 *
 * @extends PersistentObjectFactory<PickupRequest>
 */
final class PickupRequestFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return PickupRequest::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'requester' => UserFactory::new(),
            'createdAt' => \DateTimeImmutable::createFromMutable(self::faker()->dateTimeBetween('-5 days', '-1 hour')),
            'status' => PickupStatus::Draft,
            'street' => self::faker()->streetAddress(),
            'postalCode' => '69002',
            'city' => 'Lyon',
            'latitude' => '45.7640000',
            'longitude' => '4.8357000',
            'accessInfo' => null,
            'contactPhone' => null,
            'comment' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::withConstructor()->alwaysForce());
    }
}
