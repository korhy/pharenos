<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * What the gateway needs to refund a payment.
 */
final readonly class RefundRequest
{
    /**
     * @param array<string, string> $metadata
     */
    public function __construct(
        public string $paymentIntentId,
        public int $amountCents,
        public string $idempotencyKey,
        public array $metadata,
    ) {
    }
}
