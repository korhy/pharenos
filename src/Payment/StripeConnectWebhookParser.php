<?php

declare(strict_types=1);

namespace App\Payment;

use App\Payment\Exception\InvalidWebhookSignature;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Same as StripeWebhookParser for the endpoint of the collectors' accounts, which has its own secret (ADR 0009).
 */
final readonly class StripeConnectWebhookParser
{
    public function __construct(
        #[Autowire(env: 'STRIPE_CONNECT_WEBHOOK_SECRET')]
        private string $webhookSecret,
    ) {
    }

    /**
     * @throws InvalidWebhookSignature
     */
    public function parse(string $payload, string $signatureHeader): StripeAccountEventData
    {
        $event = StripeSignature::verifiedEvent($payload, $signatureHeader, $this->webhookSecret);

        return new StripeAccountEventData(
            eventId: \is_string($event['id'] ?? null) ? $event['id'] : '',
            type: \is_string($event['type'] ?? null) ? $event['type'] : '',
            accountId: \is_string($event['account'] ?? null) ? $event['account'] : '',
        );
    }
}
