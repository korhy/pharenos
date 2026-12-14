<?php

declare(strict_types=1);

namespace App\Message;

/**
 * A verified, recorded Stripe event to process (routed on `async`, `sync://` in the test env — ADR 0008).
 */
final readonly class ProcessStripeEvent
{
    public function __construct(
        public string $eventId,
        public string $type,
        public string $sessionId,
        public ?string $paymentIntentId,
        public ?string $paymentStatus,
    ) {
    }
}
