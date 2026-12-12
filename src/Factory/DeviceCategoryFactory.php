<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\DeviceCategory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<DeviceCategory>
 */
final class DeviceCategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return DeviceCategory::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'name' => 'Catégorie '.self::faker()->unique()->numberBetween(1, 1_000_000),
            'description' => self::faker()->optional()->sentence(),
            'priceCents' => self::faker()->numberBetween(5, 60) * 100,
            'isBulky' => false,
            'isActive' => true,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): DeviceCategory {
            /* @var array{name: string, description: ?string, priceCents: int, isBulky: bool, isActive: bool} $attributes */
            return (new DeviceCategory())
                ->setName($attributes['name'])
                ->setDescription($attributes['description'])
                ->setPriceCents($attributes['priceCents'])
                ->setIsBulky($attributes['isBulky'])
                ->setIsActive($attributes['isActive']);
        });
    }
}
