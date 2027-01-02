<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Payment;
use App\Enum\PaymentStatus;
use App\Repository\PaymentRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * The only service that moves a requested refund forward. Each change is made on the locked rows
 * (the request, then the payment), in one transaction with the email it sends. Webhooks and the
 * worker may come in any order.
 */
final readonly class RefundTracker
{
    public function __construct(
        private PaymentRepository $payments,
        private RefundMailer $mailer,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /** Stripe accepted the refund. A webhook may already have noted it. */
    public function sent(int $paymentId, string $refundId): void
    {
        $this->locked($this->payments->find($paymentId), static function (Payment $payment) use ($refundId): void {
            if (null === $payment->getRefundId()) {
                $payment->markRefundSent($refundId);
            }
        });
    }

    /** The application gives up on sending the refund: a person has to do it. */
    public function abandon(int $paymentId): void
    {
        $this->locked($this->payments->find($paymentId), function (Payment $payment): void {
            if (null === $payment->getRefundRequestedAt()
                || PaymentStatus::Refunded === $payment->getStatus()
                || null !== $payment->getRefundFailedAt()
                || null !== $payment->getRefundId()
            ) {
                return;
            }

            $payment->markRefundFailed(null, $this->clock->now());
            $this->mailer->sendFailureAlert($payment);
        });
    }

    public function apply(RefundEventData $event): void
    {
        $this->locked($this->payments->findOneByPaymentIntentId($event->paymentIntentId), function (Payment $payment) use ($event): void {
            if (null === $payment->getRefundRequestedAt() || $payment->getAmountCents() !== $event->amountCents) {
                $this->logger->error('Stripe: a refund the application did not ask for. Nothing changes, check it by hand.', [
                    'payment' => $payment->getId(),
                    'refund' => $event->refundId,
                    'status' => $event->status,
                    'amount_cents' => $event->amountCents,
                ]);

                return;
            }

            match ($event->status) {
                'succeeded' => $this->succeeded($payment, $event->refundId),
                'failed', 'canceled' => $this->failed($payment, $event->refundId),
                default => null,
            };
        });
    }

    private function succeeded(Payment $payment, string $refundId): void
    {
        // A failure of this very refund received first wins: Stripe sends events in any order.
        if (PaymentStatus::Refunded === $payment->getStatus()
            || (null !== $payment->getRefundFailedAt() && $payment->getRefundId() === $refundId)
        ) {
            return;
        }

        $payment->markRefunded($refundId, $this->clock->now());
        $this->mailer->sendRefunded($payment);
    }

    private function failed(Payment $payment, string $refundId): void
    {
        $otherRefund = null !== $payment->getRefundId() && $payment->getRefundId() !== $refundId;
        $failedAt = $payment->getRefundFailedAt();
        // Another refund is under way or done: this failure is an old one.
        if ($otherRefund && null === $failedAt) {
            return;
        }

        // A new failure: the first one, or that of a refund made again after it.
        $isNew = null === $failedAt || $otherRefund;
        $payment->markRefundFailed($refundId, $isNew ? $this->clock->now() : $failedAt);
        if ($isNew) {
            $this->mailer->sendFailureAlert($payment);
        }
    }

    /**
     * @param \Closure(Payment): void $change
     */
    private function locked(?Payment $payment, \Closure $change): void
    {
        if (null === $payment) {
            return;
        }

        $this->entityManager->wrapInTransaction(function () use ($payment, $change): void {
            $this->entityManager->refresh($payment->getPickupRequest(), LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($payment, LockMode::PESSIMISTIC_WRITE);
            $change($payment);
        });
    }
}
