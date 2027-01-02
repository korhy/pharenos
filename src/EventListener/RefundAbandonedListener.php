<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Message\RefundPayment;
use App\Payment\RefundTracker;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

/**
 * A refund message that will not be retried is a refund nobody will send: mark it failed and warn.
 * Runs after the retry decision (priority 100) and after the copy to the `failed` transport (-100),
 * so that the message is kept even if this fails.
 */
#[AsEventListener(priority: -200)]
final readonly class RefundAbandonedListener
{
    public function __construct(
        private RefundTracker $refundTracker,
        private ManagerRegistry $registry,
    ) {
    }

    public function __invoke(WorkerMessageFailedEvent $event): void
    {
        $message = $event->getEnvelope()->getMessage();
        if ($event->willRetry() || !$message instanceof RefundPayment) {
            return;
        }

        // A database error in the handler closes the entity manager, and it is only reset later.
        $manager = $this->registry->getManager();
        if ($manager instanceof EntityManagerInterface && !$manager->isOpen()) {
            $this->registry->resetManager();
        }

        $this->refundTracker->abandon($message->paymentId);
    }
}
