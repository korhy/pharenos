<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\PickupRequest;
use Symfony\Component\Workflow\Attribute\AsGuardListener;
use Symfony\Component\Workflow\Event\GuardEvent;

/**
 * `publish` needs a payment confirmed as paid (CDC §7).
 */
final class PublishGuard
{
    /**
     * @param GuardEvent<object> $event
     */
    #[AsGuardListener(workflow: 'pickup_request', transition: 'publish')]
    public function onGuard(GuardEvent $event): void
    {
        $request = $event->getSubject();
        if (!$request instanceof PickupRequest) {
            return;
        }

        if (true !== $request->getPayment()?->isPaid()) {
            $event->setBlocked(true, 'The payment is not confirmed.');
        }
    }
}
