<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Send to Stripe the refund asked for a payment (routed on `async`, retried with backoff).
 */
final readonly class RefundPayment
{
    public function __construct(
        public int $paymentId,
    ) {
    }
}
