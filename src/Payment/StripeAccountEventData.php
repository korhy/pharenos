<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * The few fields of a verified event of a connected account the application reads.
 */
final readonly class StripeAccountEventData
{
    public function __construct(
        public string $eventId,
        public string $type,
        public string $accountId,
    ) {
    }
}
