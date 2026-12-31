<?php

declare(strict_types=1);

namespace App\Payment;

use App\Message\RefreshPayoutAccount;
use App\Repository\CollectorProfileRepository;

/**
 * Keeps the events that may change the state of a known collector's account; the others are
 * acknowledged, not stored.
 */
final readonly class StripeConnectWebhookReceiver
{
    public function __construct(
        private CollectorProfileRepository $profiles,
        private StripeEventRecorder $recorder,
    ) {
    }

    public function receive(StripeAccountEventData $event): WebhookOutcome
    {
        if ('' === $event->eventId || 'account.updated' !== $event->type || null === $this->profiles->findOneByPaymentAccountId($event->accountId)) {
            return WebhookOutcome::Ignored;
        }

        return $this->recorder->record($event->eventId, $event->type, new RefreshPayoutAccount($event->accountId));
    }
}
