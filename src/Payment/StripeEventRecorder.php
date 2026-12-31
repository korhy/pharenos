<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\StripeEvent;
use App\Repository\StripeEventRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Records a verified Stripe event once and hands its message to Messenger (payments-stripe.md rule 3).
 */
final readonly class StripeEventRecorder
{
    public function __construct(
        private StripeEventRepository $stripeEvents,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    public function record(string $eventId, string $type, object $message): WebhookOutcome
    {
        if (null !== $this->stripeEvents->find($eventId)) {
            return WebhookOutcome::Duplicate;
        }

        try {
            // Recording and queueing in one transaction: an event is never recorded without being queued.
            $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($eventId, $type, $message): void {
                $entityManager->persist(new StripeEvent($eventId, $type, $this->clock->now()));
                $entityManager->flush();
                $this->bus->dispatch($message);
            });
        } catch (UniqueConstraintViolationException) {
            // Delivered twice at the same time: the other delivery handles it.
            return WebhookOutcome::Duplicate;
        }

        return WebhookOutcome::Queued;
    }
}
