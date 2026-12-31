<?php

declare(strict_types=1);

namespace App\Message;

/**
 * A collector's Stripe account changed: read its state again (routed like ProcessStripeEvent).
 */
final readonly class RefreshPayoutAccount
{
    public function __construct(
        public string $accountId,
    ) {
    }
}
