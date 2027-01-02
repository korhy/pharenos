<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * The few fields of a verified Stripe event the application reads.
 */
final readonly class StripeEventData
{
    public function __construct(
        public string $eventId,
        public string $type,
        public string $sessionId,
        public ?string $paymentIntentId,
        public ?string $paymentStatus,
        public ?string $clientReferenceId = null,
        public ?string $metadataPaymentId = null,
        /** Set for a `refund.*` event only. */
        public ?RefundEventData $refund = null,
    ) {
    }
}
