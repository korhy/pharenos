<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\CollectionPoint;
use App\Entity\DeviceCategory;
use App\Enum\CollectionPointType;
use App\Geo\GeoPoint;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

use function Zenstruck\Foundry\lazy;

/**
 * Collection points for tests and the demo dataset: fixed realistic coordinates, no geocoding.
 * `latitude` / `longitude` are DECIMAL(10,7) strings, `acceptedCategories` a list of DeviceCategory.
 *
 * @extends PersistentObjectFactory<CollectionPoint>
 */
final class CollectionPointFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return CollectionPoint::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'name' => 'Point de collecte '.self::faker()->unique()->numberBetween(1, 1_000_000),
            'type' => CollectionPointType::Dechetterie,
            'street' => '10 rue de la Paix',
            'postalCode' => '75002',
            'city' => 'Paris',
            'latitude' => '48.8698000',
            'longitude' => '2.3317000',
            'openingHours' => 'Lun-Sam 9h-18h',
            'source' => null,
            'isActive' => true,
            'acceptedCategories' => lazy(static fn (): array => DeviceCategoryFactory::createMany(2)),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): CollectionPoint {
            /**
             * @var array{
             *     name: string, type: CollectionPointType, street: string, postalCode: string, city: string,
             *     latitude: string, longitude: string, openingHours: ?string, source: ?string, isActive: bool,
             *     acceptedCategories: iterable<DeviceCategory>
             * } $attributes
             */
            $point = (new CollectionPoint())
                ->setName($attributes['name'])
                ->setType($attributes['type'])
                ->setStreet($attributes['street'])
                ->setPostalCode($attributes['postalCode'])
                ->setCity($attributes['city'])
                ->locate(new GeoPoint((float) $attributes['latitude'], (float) $attributes['longitude']))
                ->setOpeningHours($attributes['openingHours'])
                ->setSource($attributes['source'])
                ->setIsActive($attributes['isActive']);
            foreach ($attributes['acceptedCategories'] as $category) {
                $point->addAcceptedCategory($category);
            }

            return $point;
        });
    }
}
