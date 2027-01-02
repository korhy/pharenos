<?php

declare(strict_types=1);

namespace App\Message;

use App\Payment\RefundEventData;

/**
 * A verified, recorded refund event to process (routed like ProcessStripeEvent).
 */
final readonly class ProcessRefundEvent
{
    public function __construct(
        public string $eventId,
        public RefundEventData $refund,
    ) {
    }
}
