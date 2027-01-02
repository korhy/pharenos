<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * The fields of a verified `refund.*` event the application reads.
 */
final readonly class RefundEventData
{
    public function __construct(
        public string $refundId,
        public string $paymentIntentId,
        public string $status,
        public int $amountCents,
    ) {
    }
}
