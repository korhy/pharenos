<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ProcessRefundEvent;
use App\Payment\RefundTracker;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Idempotent: RefundTracker ignores what the payment already says.
 */
#[AsMessageHandler]
final readonly class ProcessRefundEventHandler
{
    public function __construct(
        private RefundTracker $refundTracker,
    ) {
    }

    public function __invoke(ProcessRefundEvent $message): void
    {
        $this->refundTracker->apply($message->refund);
    }
}
