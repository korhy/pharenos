<?php

declare(strict_types=1);

namespace App\Payment;

use App\Enum\PaymentStatus;
use App\Repository\PaymentRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applies a confirmed payment (the only place a payment becomes `paid`): marks it paid and
 * publishes the request. Does nothing for an unknown or replaced session, or a payment no longer pending.
 */
final readonly class PaymentConfirmer
{
    public function __construct(
        private PaymentRepository $payments,
        private WorkflowInterface $pickupRequestStateMachine,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function confirmCheckoutSession(string $sessionId, ?string $paymentIntentId): void
    {
        // One transaction: the receipt is queued on the same connection and is only kept if the payment is saved.
        $this->entityManager->wrapInTransaction(function () use ($sessionId, $paymentIntentId): void {
            $this->confirm($sessionId, $paymentIntentId);
        });
    }

    private function confirm(string $sessionId, ?string $paymentIntentId): void
    {
        $payment = $this->payments->findOneByCheckoutSessionId($sessionId);
        if (null === $payment) {
            $this->logUntracked($sessionId, $paymentIntentId);

            return;
        }

        // Same lock, same order as the draft editor and the checkout: a step saved or a checkout launched at this
        // moment either finishes first (and replaces the session, seen below) or waits for the publication.
        $request = $payment->getPickupRequest();
        $this->entityManager->refresh($request, LockMode::PESSIMISTIC_WRITE);
        $this->entityManager->refresh($payment);
        if ($payment->getCheckoutSessionId() !== $sessionId) {
            $this->logUntracked($sessionId, $paymentIntentId);

            return;
        }
        if (PaymentStatus::Pending !== $payment->getStatus()) {
            $this->logger->info('Stripe confirmation for a payment that is no longer pending.', ['session' => $sessionId]);

            return;
        }

        $payment->markPaid($paymentIntentId, $this->clock->now());

        if ($this->pickupRequestStateMachine->can($request, 'publish')) {
            $this->pickupRequestStateMachine->apply($request, 'publish');
        } else {
            $this->logger->warning('A paid request cannot be published.', ['request' => $request->getId(), 'status' => $request->getStatus()->value]);
        }

        $this->entityManager->flush();
    }

    private function logUntracked(string $sessionId, ?string $paymentIntentId): void
    {
        // The customer was charged for a session we no longer track: nothing is published, a human must handle it.
        $this->logger->error('Stripe: a paid checkout session matches no current payment. Manual handling required (refund or publish).', [
            'session' => $sessionId,
            'payment_intent' => $paymentIntentId,
        ]);
    }
}
