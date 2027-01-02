<?php

declare(strict_types=1);

namespace App\Payment;

use App\Payment\Exception\InvalidWebhookSignature;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Verifies the signature of a webhook (the only authentication of the endpoint) and extracts the event data.
 */
final readonly class StripeWebhookParser
{
    private const array REFUND_EVENTS = ['refund.created', 'refund.updated', 'refund.failed'];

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
        /** @var array{id?: mixed, type?: mixed, data?: array{object?: array<string, mixed>}} $data */
        $data = StripeSignature::verifiedEvent($payload, $signatureHeader, $this->webhookSecret);
        $object = $data['data']['object'] ?? [];
        $intent = $object['payment_intent'] ?? null;
        $status = $object['payment_status'] ?? null;
        $reference = $object['client_reference_id'] ?? null;
        $metadata = $object['metadata'] ?? null;
        $paymentId = \is_array($metadata) ? ($metadata['payment_id'] ?? null) : null;

        $type = \is_string($data['type'] ?? null) ? $data['type'] : '';

        return new StripeEventData(
            eventId: \is_string($data['id'] ?? null) ? $data['id'] : '',
            type: $type,
            sessionId: \is_string($object['id'] ?? null) ? $object['id'] : '',
            paymentIntentId: \is_string($intent) ? $intent : null,
            paymentStatus: \is_string($status) ? $status : null,
            clientReferenceId: \is_string($reference) ? $reference : null,
            metadataPaymentId: \is_string($paymentId) ? $paymentId : null,
            refund: \in_array($type, self::REFUND_EVENTS, true) ? $this->refund($object) : null,
        );
    }

    /**
     * @param array<string, mixed> $object
     */
    private function refund(array $object): ?RefundEventData
    {
        $id = $object['id'] ?? null;
        $intent = $object['payment_intent'] ?? null;
        $status = $object['status'] ?? null;
        $amount = $object['amount'] ?? null;
        if (!\is_string($id) || !\is_string($intent) || !\is_string($status) || !\is_int($amount)) {
            return null;
        }

        return new RefundEventData($id, $intent, $status, $amount);
    }
}
