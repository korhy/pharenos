<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\CollectorProfile;
use App\Enum\VehicleType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What a collector may change at any time (CDC §7.III.F). The application adds the SIRET and the charter.
 */
class CollectorSettingsData
{
    #[Assert\NotBlank(message: 'collector_profile.postal_code.not_blank')]
    #[Assert\Regex(pattern: '/^\d{5}$/D', message: 'collector_profile.postal_code.invalid')]
    public string $postalCode = '';

    #[Assert\NotBlank(message: 'collector_profile.city.not_blank')]
    #[Assert\Length(max: 120, maxMessage: 'collector_profile.city.too_long')]
    public string $city = '';

    #[Assert\NotNull(message: 'collector_profile.radius.not_blank')]
    #[Assert\Choice(choices: CollectorProfile::RADII_KM, message: 'collector_profile.radius.invalid')]
    public ?int $radiusKm = null;

    #[Assert\NotNull(message: 'collector_profile.vehicle_type.not_blank')]
    public ?VehicleType $vehicleType = null;

    public static function fromProfile(CollectorProfile $profile): self
    {
        $data = new self();
        $data->postalCode = $profile->getBasePostalCode();
        $data->city = $profile->getBaseCity();
        $data->radiusKm = $profile->getRadiusKm();
        $data->vehicleType = $profile->getVehicleType();

        return $data;
    }
}
