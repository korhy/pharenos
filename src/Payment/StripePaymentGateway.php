<?php

declare(strict_types=1);

namespace App\Payment;

use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stripe Checkout through the official SDK. No card data ever reaches the application.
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
            throw new PaymentGatewayUnavailable('Stripe could not create the checkout session.', previous: $exception);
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
                throw new PaymentGatewayUnavailable('Stripe could not expire the checkout session.', previous: $retrieveFailure);
            }
            if ($stillOpen) {
                throw new PaymentGatewayUnavailable('Stripe could not expire the checkout session.', previous: $exception);
            }
        } catch (ApiErrorException $exception) {
            throw new PaymentGatewayUnavailable('Stripe could not expire the checkout session.', previous: $exception);
        }
    }

    private function client(): StripeClient
    {
        if ('' === $this->secretKey) {
            throw new PaymentGatewayUnavailable('STRIPE_SECRET_KEY is not configured.');
        }

        return $this->client ??= new StripeClient([
            'api_key' => $this->secretKey,
            'stripe_version' => self::API_VERSION,
        ]);
    }
}
