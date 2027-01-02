<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Reason of a cancellation (CDC §7.II.C).
 */
final class CancellationData
{
    /** A browser sends line breaks as two characters: they count as one. */
    #[Assert\NotBlank(message: 'pickup_request.cancel_reason.not_blank', normalizer: 'trim')]
    #[Assert\Length(max: 255, maxMessage: 'pickup_request.cancel_reason.too_long')]
    public string $reason = '' {
        set => str_replace("\r\n", "\n", $value);
    }
}
