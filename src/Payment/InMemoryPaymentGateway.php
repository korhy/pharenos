<?php

declare(strict_types=1);

namespace App\Payment;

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
