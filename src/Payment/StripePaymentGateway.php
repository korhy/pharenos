<?php

declare(strict_types=1);

namespace App\Payment;

use App\Payment\Exception\RefundRejected;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\RateLimitException;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stripe Checkout and Connect through the official SDK. No card, identity or bank data ever reaches the application.
 */
final class StripePaymentGateway implements PaymentGatewayInterface
{
    /**
     * Pinned on purpose: the webhook endpoint in the Stripe dashboard must use the same version (README).
     */
    public const string API_VERSION = '2026-11-18.endive';

    private ?StripeClient $client = null;

    public function __construct(
        #[Autowire(env: 'STRIPE_SECRET_KEY')]
        private readonly string $secretKey,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function createCheckoutSession(CheckoutRequest $request): CheckoutSession
    {
        $lines = [];
        foreach ($request->lines as $line) {
            $lines[] = [
                'quantity' => $line->quantity,
                'price_data' => [
                    'currency' => $request->currency,
                    'unit_amount' => $line->unitAmountCents,
                    'product_data' => ['name' => $line->label],
                ],
            ];
        }

        try {
            $session = $this->client()->checkout->sessions->create([
                'mode' => 'payment',
                'line_items' => $lines,
                'client_reference_id' => $request->clientReferenceId,
                'metadata' => $request->metadata,
                'customer_email' => $request->customerEmail,
                'success_url' => $request->successUrl,
                'cancel_url' => $request->cancelUrl,
            ]);
        } catch (ApiErrorException $exception) {
            throw $this->unavailable('Stripe could not create the checkout session.', $exception);
        }

        if (!\is_string($session->url) || '' === $session->url) {
            throw new PaymentGatewayUnavailable('Stripe returned a session without URL.');
        }

        return new CheckoutSession((string) $session->id, $session->url);
    }

    public function expireCheckoutSession(string $sessionId): void
    {
        try {
            $this->client()->checkout->sessions->expire($sessionId);
        } catch (InvalidRequestException $exception) {
            // Harmless only if the session is no longer open (expired or completed): the webhook acts on the current session only.
            try {
                $stillOpen = 'open' === $this->client()->checkout->sessions->retrieve($sessionId)->status;
            } catch (ApiErrorException $retrieveFailure) {
                throw $this->unavailable('Stripe could not expire the checkout session.', $retrieveFailure);
            }
            if ($stillOpen) {
                throw $this->unavailable('Stripe could not expire the checkout session.', $exception);
            }
        } catch (ApiErrorException $exception) {
            throw $this->unavailable('Stripe could not expire the checkout session.', $exception);
        }
    }

    public function refund(RefundRequest $request): string
    {
        try {
            $refund = $this->client()->refunds->create([
                'payment_intent' => $request->paymentIntentId,
                'amount' => $request->amountCents,
                'metadata' => $request->metadata,
            ], ['idempotency_key' => $request->idempotencyKey]);
        } catch (RateLimitException $exception) {
            // Extends InvalidRequestException, but passes with time.
            throw $this->unavailable('Stripe could not create the refund.', $exception);
        } catch (InvalidRequestException $exception) {
            $this->logger->error('Stripe rejected the refund.', $this->errorContext($exception) + ['payment_intent' => $request->paymentIntentId]);

            throw new RefundRejected('Stripe rejected the refund.', previous: $exception);
        } catch (ApiErrorException $exception) {
            throw $this->unavailable('Stripe could not create the refund.', $exception);
        }

        return (string) $refund->id;
    }

    public function createPayoutAccount(string $email, string $idempotencyKey): string
    {
        try {
            // Transfers only: Stripe then requires the platform to bear the fees and the negative balances (ADR 0009).
            $account = $this->client()->v2->core->accounts->create([
                'contact_email' => $email,
                'dashboard' => 'express',
                'identity' => ['country' => 'fr'],
                'defaults' => ['responsibilities' => ['fees_collector' => 'application', 'losses_collector' => 'application']],
                'configuration' => ['recipient' => ['capabilities' => ['stripe_balance' => ['stripe_transfers' => ['requested' => true]]]]],
            ], ['idempotency_key' => $idempotencyKey]);
        } catch (ApiErrorException $exception) {
            throw $this->unavailable('Stripe could not create the payout account.', $exception);
        }

        return $account->id;
    }

    public function createOnboardingLink(string $accountId, string $returnUrl, string $refreshUrl): string
    {
        return $this->createAccountLink($accountId, ['type' => 'account_onboarding', 'account_onboarding' => [
            // Everything at once: no payout blocked later by a missing document.
            'collection_options' => ['fields' => 'eventually_due'],
            'refresh_url' => $refreshUrl,
            'return_url' => $returnUrl,
        ]]);
    }

    public function createDashboardLink(string $accountId, string $refreshUrl): string
    {
        return $this->createAccountLink($accountId, ['type' => 'account_dashboard', 'account_dashboard' => ['refresh_url' => $refreshUrl]]);
    }

    public function isPayoutAccountReady(string $accountId): bool
    {
        try {
            $account = $this->client()->v2->core->accounts->retrieve($accountId, ['include' => ['configuration.recipient']]);
        } catch (ApiErrorException $exception) {
            throw $this->unavailable('Stripe could not read the payout account.', $exception);
        }

        /** @var array{closed?: ?bool, configuration?: ?array{recipient?: ?array{capabilities?: ?array{stripe_balance?: array<string, array{status?: string}>}}}} $data */
        $data = $account->toArray();
        $capabilities = $data['configuration']['recipient']['capabilities']['stripe_balance'] ?? [];

        return true !== ($data['closed'] ?? false)
            && 'active' === ($capabilities['stripe_transfers']['status'] ?? null)
            && 'active' === ($capabilities['payouts']['status'] ?? null);
    }

    /**
     * @param array{type: string, account_onboarding?: array{collection_options: array{fields: string}, refresh_url: string, return_url: string}, account_dashboard?: array{refresh_url: string}} $useCase
     */
    private function createAccountLink(string $accountId, array $useCase): string
    {
        try {
            return $this->client()->v2->core->accountLinks->create(['account' => $accountId, 'use_case' => $useCase])->url;
        } catch (ApiErrorException $exception) {
            throw $this->unavailable('Stripe could not create the account link.', $exception);
        }
    }

    /**
     * The person only reads « Stripe ne répond pas »: the reason goes to the log. Stripe masks the key in its messages.
     */
    private function unavailable(string $message, ?ApiErrorException $exception = null): PaymentGatewayUnavailable
    {
        $this->logger->error($message, null === $exception ? [] : $this->errorContext($exception));

        return new PaymentGatewayUnavailable($message, previous: $exception);
    }

    /**
     * @return array<string, mixed>
     */
    private function errorContext(ApiErrorException $exception): array
    {
        return [
            'stripe_error' => $exception->getMessage(),
            'stripe_code' => $exception->getStripeCode(),
            'http_status' => $exception->getHttpStatus(),
            'request_id' => $exception->getRequestId(),
        ];
    }

    private function client(): StripeClient
    {
        if ('' === $this->secretKey) {
            throw $this->unavailable('STRIPE_SECRET_KEY is not configured.');
        }

        return $this->client ??= new StripeClient([
            'api_key' => $this->secretKey,
            'stripe_version' => self::API_VERSION,
        ]);
    }
}
