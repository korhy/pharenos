<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Reason of a refusal or of a withdrawal, sent to the candidate (CDC §7.IV.C).
 */
final class CollectorRejectionData
{
    /** A browser sends line breaks as two characters: they count as one. */
    #[Assert\NotBlank(message: 'collector_profile.rejection_reason.not_blank', normalizer: 'trim')]
    #[Assert\Length(max: 1000, maxMessage: 'collector_profile.rejection_reason.too_long')]
    public string $reason = '' {
        set => str_replace("\r\n", "\n", $value);
    }
}
