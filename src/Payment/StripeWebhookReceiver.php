<?php

declare(strict_types=1);

namespace App\Payment;

use App\Message\ProcessRefundEvent;
use App\Message\ProcessStripeEvent;
use App\Repository\PaymentRepository;
use Psr\Log\LoggerInterface;

/**
 * Hands the events of our payments to the recorder.
 * Events that concern none of our current payments are acknowledged, not stored.
 */
final readonly class StripeWebhookReceiver
{
    public function __construct(
        private PaymentRepository $payments,
        private StripeEventRecorder $recorder,
        private LoggerInterface $logger,
    ) {
    }

    public function receive(StripeEventData $event): WebhookOutcome
    {
        if (null !== $event->refund) {
            return $this->receiveRefund($event, $event->refund);
        }

        if ('' === $event->eventId || null === $this->payments->findOneByCheckoutSessionId($event->sessionId)) {
            $this->logIgnored($event);

            return WebhookOutcome::Ignored;
        }

        return $this->recorder->record(
            $event->eventId,
            $event->type,
            new ProcessStripeEvent($event->eventId, $event->type, $event->sessionId, $event->paymentIntentId, $event->paymentStatus),
        );
    }

    private function receiveRefund(StripeEventData $event, RefundEventData $refund): WebhookOutcome
    {
        if ('' === $event->eventId || null === $this->payments->findOneByPaymentIntentId($refund->paymentIntentId)) {
            $this->logger->info('Stripe event ignored: no matching payment.', [
                'event' => $event->eventId,
                'type' => $event->type,
                'refund' => $refund->refundId,
                'payment_intent' => $refund->paymentIntentId,
            ]);

            return WebhookOutcome::Ignored;
        }

        return $this->recorder->record($event->eventId, $event->type, new ProcessRefundEvent($event->eventId, $refund));
    }

    private function logIgnored(StripeEventData $event): void
    {
        $context = [
            'event' => $event->eventId,
            'type' => $event->type,
            'session' => $event->sessionId,
            'payment_intent' => $event->paymentIntentId,
            'client_reference_id' => $event->clientReferenceId,
            'payment_id' => $event->metadataPaymentId,
        ];

        if ('checkout.session.completed' === $event->type && 'paid' === $event->paymentStatus) {
            // The customer was charged for a session we no longer track: nothing is published, a human must handle it.
            $this->logger->error('Stripe: a paid checkout session matches no current payment. Manual handling required (refund or publish).', $context);

            return;
        }

        $this->logger->info('Stripe event ignored: no matching checkout session.', $context);
    }
}
