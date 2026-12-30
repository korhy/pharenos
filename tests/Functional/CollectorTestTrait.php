<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Factory\CollectorProfileFactory;
use App\Repository\CollectorProfileRepository;

/**
 * Data builders shared by the collector-profile functional tests (spec 004).
 */
trait CollectorTestTrait
{
    use AdminTestTrait;

    /** Valid Luhn keys. */
    private const string SIRET = '73282932000074';
    private const string OTHER_SIRET = '55208131766522';

    /**
     * The reference application: Paris, 10 km, car, charter accepted.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function applicationData(array $overrides = []): array
    {
        return $overrides + [
            'postalCode' => '75002',
            'city' => 'Paris',
            'radiusKm' => '10',
            'vehicleType' => 'car',
            'siret' => self::SIRET,
            'charterAccepted' => '1',
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function settingsData(array $overrides = []): array
    {
        return $overrides + [
            'postalCode' => '75002',
            'city' => 'Paris',
            'radiusKm' => '20',
            'vehicleType' => 'van',
        ];
    }

    /**
     * A profile located in Lyon: unchanged coordinates prove that nothing was geocoded again.
     *
     * @param array<string, mixed> $attributes
     */
    private static function profileInLyon(User $user, array $attributes = [], bool $approved = false): CollectorProfile
    {
        $factory = $approved ? CollectorProfileFactory::new()->approved() : CollectorProfileFactory::new();

        return $factory->create($attributes + [
            'user' => $user,
            'siret' => self::SIRET,
            'postalCode' => '69002',
            'city' => 'Lyon',
            'latitude' => '45.7640000',
            'longitude' => '4.8357000',
            'appliedAt' => new \DateTimeImmutable('2026-11-23 09:00:00'),
        ]);
    }

    private static function reloadProfile(User $user): CollectorProfile
    {
        $userId = $user->getId();
        $em = self::entityManager();
        $em->clear();
        $managed = $em->find(User::class, $userId);
        self::assertNotNull($managed);
        $profile = static::getContainer()->get(CollectorProfileRepository::class)->findOneByUser($managed);
        self::assertNotNull($profile);

        return $profile;
    }

    /**
     * Everything that is stored about the profile of an account.
     *
     * @return array<string, mixed>
     */
    private static function profileState(User $user): array
    {
        $profile = self::reloadProfile($user);
        $point = $profile->getGeoPoint();

        return [
            'status' => $profile->getStatus()->value,
            'siret' => $profile->getSiret(),
            'vehicleType' => $profile->getVehicleType()->value,
            'radiusKm' => $profile->getRadiusKm(),
            'postalCode' => $profile->getBasePostalCode(),
            'city' => $profile->getBaseCity(),
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'appliedAt' => $profile->getAppliedAt()->format('Y-m-d H:i:s'),
            'charterAcceptedAt' => $profile->getCharterAcceptedAt()->format('Y-m-d H:i:s'),
        ];
    }
}
