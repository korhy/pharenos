<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\StripeEvent;
use App\Message\ProcessStripeEvent;
use App\Repository\PaymentRepository;
use App\Repository\StripeEventRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Records a verified Stripe event once and hands it to Messenger (payments-stripe.md rule 3).
 * Events that concern none of our current payments are acknowledged, not stored.
 */
final readonly class StripeWebhookReceiver
{
    public function __construct(
        private PaymentRepository $payments,
        private StripeEventRepository $stripeEvents,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function receive(StripeEventData $event): WebhookOutcome
    {
        if ('' === $event->eventId || null === $this->payments->findOneByCheckoutSessionId($event->sessionId)) {
            $this->logIgnored($event);

            return WebhookOutcome::Ignored;
        }

        if (null !== $this->stripeEvents->find($event->eventId)) {
            return WebhookOutcome::Duplicate;
        }

        try {
            // Recording and queueing in one transaction: an event is never recorded without being queued.
            $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($event): void {
                $entityManager->persist(new StripeEvent($event->eventId, $event->type, $this->clock->now()));
                $entityManager->flush();
                $this->bus->dispatch(new ProcessStripeEvent($event->eventId, $event->type, $event->sessionId, $event->paymentIntentId, $event->paymentStatus));
            });
        } catch (UniqueConstraintViolationException) {
            // Delivered twice at the same time: the other delivery handles it.
            return WebhookOutcome::Duplicate;
        }

        return WebhookOutcome::Queued;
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
