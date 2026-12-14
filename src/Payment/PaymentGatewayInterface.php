<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * The only door to Stripe (payments-stripe.md). The test environment aliases it to the in-memory fake.
 */
interface PaymentGatewayInterface
{
    public function createCheckoutSession(CheckoutRequest $request): CheckoutSession;

    /**
     * Expires an open session so it can no longer be paid.
     */
    public function expireCheckoutSession(string $sessionId): void;
}
