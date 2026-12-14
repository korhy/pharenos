<?php

declare(strict_types=1);

namespace App\Payment;

use App\Payment\Exception\InvalidWebhookSignature;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Verifies the signature of a webhook (the only authentication of the endpoint) and extracts the event data.
 */
final readonly class StripeWebhookParser
{
    public function __construct(
        #[Autowire(env: 'STRIPE_WEBHOOK_SECRET')]
        private string $webhookSecret,
    ) {
    }

    /**
     * @throws InvalidWebhookSignature the secret is missing, the signature is wrong, stale or malformed, or the body is not an event
     */
    public function parse(string $payload, string $signatureHeader): StripeEventData
    {
        // An empty secret would make any payload « validly » signed: never accept in that case.
        if ('' === $this->webhookSecret) {
            throw new InvalidWebhookSignature('The webhook secret is not configured.');
        }

        try {
            $event = Webhook::constructEvent($payload, $signatureHeader, $this->webhookSecret);
        } catch (SignatureVerificationException|UnexpectedValueException $exception) {
            throw new InvalidWebhookSignature('Invalid Stripe webhook.', previous: $exception);
        }

        /** @var array{id?: mixed, type?: mixed, data?: array{object?: array<string, mixed>}} $data */
        $data = $event->toArray();
        $object = $data['data']['object'] ?? [];
        $intent = $object['payment_intent'] ?? null;
        $status = $object['payment_status'] ?? null;
        $reference = $object['client_reference_id'] ?? null;
        $metadata = $object['metadata'] ?? null;
        $paymentId = \is_array($metadata) ? ($metadata['payment_id'] ?? null) : null;

        return new StripeEventData(
            eventId: \is_string($data['id'] ?? null) ? $data['id'] : '',
            type: \is_string($data['type'] ?? null) ? $data['type'] : '',
            sessionId: \is_string($object['id'] ?? null) ? $object['id'] : '',
            paymentIntentId: \is_string($intent) ? $intent : null,
            paymentStatus: \is_string($status) ? $status : null,
            clientReferenceId: \is_string($reference) ? $reference : null,
            metadataPaymentId: \is_string($paymentId) ? $paymentId : null,
        );
    }
}
