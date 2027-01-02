<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Enum\PaymentStatus;
use App\Message\RefundPayment;
use App\Payment\Exception\RefundRejected;
use App\Payment\PaymentGatewayInterface;
use App\Payment\RefundRequest;
use App\Payment\RefundTracker;
use App\Repository\PaymentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Sends a refund to Stripe, outside any transaction or lock. An unavailable Stripe comes out as an
 * exception so that Messenger retries; the idempotency key keeps a replay from refunding twice.
 */
#[AsMessageHandler]
final readonly class RefundPaymentHandler
{
    public function __construct(
        private PaymentRepository $payments,
        private PaymentGatewayInterface $paymentGateway,
        private RefundTracker $refundTracker,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(RefundPayment $message): void
    {
        $payment = $this->payments->find($message->paymentId);
        if (null === $payment) {
            return;
        }
        $this->entityManager->refresh($payment);
        if (null === $payment->getRefundRequestedAt() || PaymentStatus::Refunded === $payment->getStatus() || null !== $payment->getRefundId()) {
            return;
        }

        $paymentIntentId = $payment->getPaymentIntentId();
        if (null === $paymentIntentId) {
            $this->refundTracker->abandon($message->paymentId);

            return;
        }

        try {
            $refundId = $this->paymentGateway->refund(new RefundRequest(
                paymentIntentId: $paymentIntentId,
                amountCents: $payment->getAmountCents(),
                idempotencyKey: 'refund-'.$payment->getPickupRequest()->getReference(),
                metadata: ['payment_id' => (string) $message->paymentId],
            ));
        } catch (RefundRejected) {
            $this->refundTracker->abandon($message->paymentId);

            return;
        }

        $this->refundTracker->sent($message->paymentId, $refundId);
    }
}
