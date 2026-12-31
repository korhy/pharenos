<?php

declare(strict_types=1);

namespace App\Collector;

use App\Collector\Exception\AlreadyApplied;
use App\Collector\Exception\ReviewNotAllowed;
use App\Collector\Exception\SiretAlreadyUsed;
use App\Dto\CollectorApplicationData;
use App\Dto\CollectorSettingsData;
use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Enum\CollectorStatus;
use App\Enum\VehicleType;
use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;
use App\Geo\Geocoder;
use App\Repository\CollectorProfileRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Creates and updates collector profiles from validated data. The base city is geocoded first, so
 * a refused city changes nothing.
 */
final readonly class CollectorProfileEditor
{
    public function __construct(
        private Geocoder $geocoder,
        private CollectorProfileRepository $profiles,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws AlreadyApplied       the account already has a profile
     * @throws SiretAlreadyUsed     another account declared this SIRET
     * @throws AddressNotFound      the city is not recognised
     * @throws GeocodingUnavailable the geocoding service failed
     */
    public function apply(User $user, CollectorApplicationData $data): CollectorProfile
    {
        if (null !== $this->profiles->findOneByUser($user)) {
            throw new AlreadyApplied('This account already has a collector profile.');
        }

        [$radiusKm, $vehicleType] = $this->requiredChoices($data);
        $profile = new CollectorProfile(
            $user,
            $data->siret,
            $vehicleType,
            $radiusKm,
            $data->postalCode,
            $data->city,
            $this->geocoder->geocodeCity($data->postalCode, $data->city),
            $this->clock->now(),
        );

        try {
            $this->entityManager->persist($profile);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            // Two submissions at the same time: the unique indexes (user, SIRET) keep the first one.
            throw null !== $this->profiles->findOneByUser($user) ? new AlreadyApplied('This account already has a collector profile.', 0, $exception) : new SiretAlreadyUsed('Another account has already declared this SIRET.', 0, $exception);
        }

        return $profile;
    }

    /**
     * @throws AddressNotFound      the city is not recognised
     * @throws GeocodingUnavailable the geocoding service failed
     */
    public function update(CollectorProfile $profile, CollectorSettingsData $data): void
    {
        [$radiusKm, $vehicleType] = $this->requiredChoices($data);

        if ($data->postalCode !== $profile->getBasePostalCode() || $data->city !== $profile->getBaseCity()) {
            $profile->setBase($data->postalCode, $data->city, $this->geocoder->geocodeCity($data->postalCode, $data->city));
        }
        $profile->setRadiusKm($radiusKm)->setVehicleType($vehicleType);

        $this->entityManager->flush();
    }

    /**
     * A new application from a rejected candidate.
     *
     * @throws ReviewNotAllowed     the profile is no longer rejected
     * @throws SiretAlreadyUsed     another account declared this SIRET
     * @throws AddressNotFound      the city is not recognised
     * @throws GeocodingUnavailable the geocoding service failed
     */
    public function resubmit(CollectorProfile $profile, CollectorApplicationData $data): void
    {
        [$radiusKm, $vehicleType] = $this->requiredChoices($data);
        $position = $this->geocoder->geocodeCity($data->postalCode, $data->city);

        try {
            $this->entityManager->wrapInTransaction(function () use ($profile, $data, $radiusKm, $vehicleType, $position): void {
                $this->entityManager->refresh($profile, LockMode::PESSIMISTIC_WRITE);
                if (CollectorStatus::Rejected !== $profile->getStatus()) {
                    throw new ReviewNotAllowed('Only a rejected profile can be resubmitted.');
                }
                $profile->resubmit($data->siret, $vehicleType, $radiusKm, $data->postalCode, $data->city, $position, $this->clock->now());
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new SiretAlreadyUsed('Another account has already declared this SIRET.', 0, $exception);
        }
    }

    /**
     * @return array{int, VehicleType}
     */
    private function requiredChoices(CollectorSettingsData $data): array
    {
        if (null === $data->radiusKm || null === $data->vehicleType) {
            throw new \LogicException('The data must be validated first.');
        }

        return [$data->radiusKm, $data->vehicleType];
    }
}
