<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * What the gateway needs to open a hosted payment page.
 */
final readonly class CheckoutRequest
{
    /**
     * @param list<CheckoutLine>    $lines
     * @param array<string, string> $metadata
     */
    public function __construct(
        public array $lines,
        public string $clientReferenceId,
        public array $metadata,
        public string $customerEmail,
        public string $successUrl,
        public string $cancelUrl,
        public string $currency = 'eur',
    ) {
    }
}
