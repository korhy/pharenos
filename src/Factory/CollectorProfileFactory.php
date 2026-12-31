<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Enum\CollectorStatus;
use App\Enum\VehicleType;
use App\Geo\GeoPoint;
use Faker\Calculator\Luhn;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Collector profiles for tests and the demo dataset: pending by default, fixed coordinates, no
 * geocoding. `latitude` / `longitude` are DECIMAL(10,7) strings.
 *
 * @extends PersistentObjectFactory<CollectorProfile>
 */
final class CollectorProfileFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return CollectorProfile::class;
    }

    public function approved(): self
    {
        return $this->with(['status' => CollectorStatus::Approved]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'user' => UserFactory::new(),
            'status' => CollectorStatus::Pending,
            'siret' => self::randomSiret(),
            'vehicleType' => VehicleType::Car,
            'radiusKm' => 10,
            'postalCode' => '75002',
            'city' => 'Paris',
            'latitude' => '48.8566000',
            'longitude' => '2.3522000',
            'appliedAt' => new \DateTimeImmutable('2026-12-01 10:00:00'),
            'paymentAccountId' => null,
            'payoutsEnabled' => false,
        ];
    }

    /** Unique per account: 13 random digits and the Luhn key. */
    private static function randomSiret(): string
    {
        $digits = self::faker()->unique()->numerify(str_repeat('#', 13));

        return $digits.Luhn::computeCheckDigit($digits);
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): CollectorProfile {
            /*
             * @var array{
             *     user: User, status: CollectorStatus, siret: string, vehicleType: VehicleType, radiusKm: int,
             *     postalCode: string, city: string, latitude: string, longitude: string, appliedAt: \DateTimeImmutable,
             *     paymentAccountId: ?string, payoutsEnabled: bool
             * } $attributes
             */
            $profile = (new CollectorProfile(
                $attributes['user'],
                $attributes['siret'],
                $attributes['vehicleType'],
                $attributes['radiusKm'],
                $attributes['postalCode'],
                $attributes['city'],
                new GeoPoint((float) $attributes['latitude'], (float) $attributes['longitude']),
                $attributes['appliedAt'],
            ))->setStatus($attributes['status'])->setPayoutsEnabled($attributes['payoutsEnabled']);

            return null === $attributes['paymentAccountId'] ? $profile : $profile->attachPaymentAccount($attributes['paymentAccountId']);
        });
    }
}
