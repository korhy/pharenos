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

    /**
     * Gives money back to the card of a payment. The same idempotency key never refunds twice.
     *
     * @return string the refund id
     *
     * @throws Exception\RefundRejected  Stripe refuses this refund: trying again is useless
     * @throws PaymentGatewayUnavailable try again later
     */
    public function refund(RefundRequest $request): string;

    /**
     * Creates the account that will receive a collector's transfers. Only the email leaves the application.
     *
     * @return string the account id
     */
    public function createPayoutAccount(string $email, string $idempotencyKey): string;

    /**
     * @return string single-use URL of the hosted onboarding, valid a few minutes
     */
    public function createOnboardingLink(string $accountId, string $returnUrl, string $refreshUrl): string;

    /**
     * @return string single-use URL of the collector's hosted dashboard, valid a few minutes
     */
    public function createDashboardLink(string $accountId, string $refreshUrl): string;

    /**
     * Whether the account can receive transfers and pay them out to its bank account.
     */
    public function isPayoutAccountReady(string $accountId): bool;
}
