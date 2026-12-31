<?php

declare(strict_types=1);

namespace App\Payment;

use App\Payment\Exception\InvalidWebhookSignature;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;

/**
 * The only authentication of the webhook endpoints. Each endpoint has its own secret.
 */
final class StripeSignature
{
    /**
     * @return array<string, mixed> the event
     *
     * @throws InvalidWebhookSignature the secret is missing, the signature is wrong, stale or malformed, or the body is not an event
     */
    public static function verifiedEvent(string $payload, string $signatureHeader, string $secret): array
    {
        // An empty secret would make any payload « validly » signed: never accept in that case.
        if ('' === $secret) {
            throw new InvalidWebhookSignature('The webhook secret is not configured.');
        }

        try {
            return Webhook::constructEvent($payload, $signatureHeader, $secret)->toArray();
        } catch (SignatureVerificationException|UnexpectedValueException $exception) {
            throw new InvalidWebhookSignature('Invalid Stripe webhook.', previous: $exception);
        }
    }
}
