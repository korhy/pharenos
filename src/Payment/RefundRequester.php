<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\PickupRequest;
use App\Message\RefundPayment;
use App\Repository\PaymentRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Asks for the full refund of a request that ends before the collection. Called inside the
 * transaction that ends it, with the request already locked.
 */
final readonly class RefundRequester
{
    public function __construct(
        private PaymentRepository $payments,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function request(PickupRequest $request): void
    {
        $payment = $this->payments->findOneBy(['pickupRequest' => $request]);
        if (null !== $payment) {
            $this->entityManager->refresh($payment, LockMode::PESSIMISTIC_WRITE);
        }
        if (null === $payment || !$payment->isPaid()) {
            $this->logger->error('A request ends without a paid payment: nothing is refunded.', ['request' => $request->getId()]);

            return;
        }

        $payment->requestRefund($this->clock->now());
        $this->bus->dispatch(new RefundPayment($payment->getId() ?? throw new \LogicException('The payment is not saved.')));
    }
}
