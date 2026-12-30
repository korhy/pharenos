<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\CollectorProfile;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * « Devenir collecteur » (CDC §7.III.A).
 */
#[UniqueEntity(fields: ['siret'], message: 'collector_profile.siret.already_used', entityClass: CollectorProfile::class, errorPath: 'siret')]
final class CollectorApplicationData extends CollectorSettingsData
{
    /** People copy it in groups (« 732 829 320 00074 »): spaces are dropped. */
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'collector_profile.siret.not_blank'),
        new Assert\Regex(pattern: '/^\d{14}$/D', message: 'collector_profile.siret.invalid'),
        new Assert\Luhn(message: 'collector_profile.siret.invalid'),
    ])]
    public string $siret = '' {
        set => (string) preg_replace('/\s+/u', '', $value);
    }

    #[Assert\IsTrue(message: 'collector_profile.charter.must_be_accepted')]
    public bool $charterAccepted = false;
}
