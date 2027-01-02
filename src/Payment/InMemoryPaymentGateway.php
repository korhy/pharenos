<?php

declare(strict_types=1);

namespace App\Payment;

use App\Payment\Exception\RefundRejected;

/**
 * Test-environment gateway (aliased in `when@test`): no network, a journal of the calls for assertions.
 * Session ids are random so that several processes (E2E server) never collide on the unique column.
 */
final class InMemoryPaymentGateway implements PaymentGatewayInterface
{
    /** @var list<CheckoutRequest> */
    private array $createdRequests = [];

    /** @var list<string> */
    private array $expiredSessionIds = [];

    private bool $failExpiries = false;

    /** @var array<string, string> refund ids by idempotency key */
    private array $refundIds = [];

    /** @var list<RefundRequest> */
    private array $createdRefunds = [];

    private bool $failRefunds = false;

    private bool $rejectRefunds = false;

    /** @var list<array{email: string, idempotencyKey: string}> */
    private array $createdPayoutAccounts = [];

    /** @var list<string> */
    private array $restrictedPayoutAccounts = [];

    private bool $failPayoutAccounts = false;

    private bool $failAccountLinks = false;

    /**
     * While on, expiring a session fails as when Stripe cannot confirm it: nothing is recorded.
     */
    public function failExpiries(bool $fail = true): void
    {
        $this->failExpiries = $fail;
    }

    public function createCheckoutSession(CheckoutRequest $request): CheckoutSession
    {
        $this->createdRequests[] = $request;
        $id = 'cs_test_'.bin2hex(random_bytes(8));

        return new CheckoutSession($id, 'https://checkout.stripe.test/pay/'.$id);
    }

    public function expireCheckoutSession(string $sessionId): void
    {
        if ($this->failExpiries) {
            throw new PaymentGatewayUnavailable('Simulated Stripe failure while expiring the session.');
        }

        $this->expiredSessionIds[] = $sessionId;
    }

    public function failRefunds(bool $fail = true): void
    {
        $this->failRefunds = $fail;
    }

    public function rejectRefunds(bool $reject = true): void
    {
        $this->rejectRefunds = $reject;
    }

    public function refund(RefundRequest $request): string
    {
        if ($this->failRefunds) {
            throw new PaymentGatewayUnavailable('Simulated Stripe failure while refunding.');
        }
        if ($this->rejectRefunds) {
            throw new RefundRejected('Simulated Stripe refusal of the refund.');
        }
        if (!isset($this->refundIds[$request->idempotencyKey])) {
            $this->createdRefunds[] = $request;
            $this->refundIds[$request->idempotencyKey] = 're_test_'.bin2hex(random_bytes(8));
        }

        return $this->refundIds[$request->idempotencyKey];
    }

    /**
     * @return list<RefundRequest>
     */
    public function createdRefunds(): array
    {
        return $this->createdRefunds;
    }

    public function failPayoutAccounts(bool $fail = true): void
    {
        $this->failPayoutAccounts = $fail;
    }

    public function failAccountLinks(bool $fail = true): void
    {
        $this->failAccountLinks = $fail;
    }

    /**
     * Accounts are ready unless restricted: the E2E server keeps no memory between two requests.
     */
    public function restrictPayoutAccount(string $accountId): void
    {
        $this->restrictedPayoutAccounts[] = $accountId;
    }

    public function createPayoutAccount(string $email, string $idempotencyKey): string
    {
        if ($this->failPayoutAccounts) {
            throw new PaymentGatewayUnavailable('Simulated Stripe failure while creating the account.');
        }
        $this->createdPayoutAccounts[] = ['email' => $email, 'idempotencyKey' => $idempotencyKey];

        return 'acct_test_'.bin2hex(random_bytes(8));
    }

    public function createOnboardingLink(string $accountId, string $returnUrl, string $refreshUrl): string
    {
        if ($this->failAccountLinks) {
            throw new PaymentGatewayUnavailable('Simulated Stripe failure while creating the link.');
        }

        return 'https://connect.stripe.test/onboarding/'.$accountId;
    }

    public function createDashboardLink(string $accountId, string $refreshUrl): string
    {
        return 'https://connect.stripe.test/dashboard/'.$accountId;
    }

    public function isPayoutAccountReady(string $accountId): bool
    {
        return !\in_array($accountId, $this->restrictedPayoutAccounts, true);
    }

    /**
     * @return list<array{email: string, idempotencyKey: string}>
     */
    public function createdPayoutAccounts(): array
    {
        return $this->createdPayoutAccounts;
    }

    /**
     * @return list<CheckoutRequest>
     */
    public function createdRequests(): array
    {
        return $this->createdRequests;
    }

    /**
     * @return list<string>
     */
    public function expiredSessionIds(): array
    {
        return $this->expiredSessionIds;
    }
}
