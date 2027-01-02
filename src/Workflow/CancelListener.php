<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\PickupRequest;
use App\Payment\RefundRequester;
use App\PickupRequest\CancellationMailer;
use Psr\Clock\ClockInterface;
use Symfony\Component\Workflow\Attribute\AsCompletedListener;
use Symfony\Component\Workflow\Attribute\AsTransitionListener;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Event\TransitionEvent;

/**
 * Effects of `cancel`: date and reason, then the refund and the email to the collector (both queued).
 */
final readonly class CancelListener
{
    public function __construct(
        private RefundRequester $refundRequester,
        private CancellationMailer $mailer,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param TransitionEvent<object> $event
     */
    #[AsTransitionListener(workflow: 'pickup_request', transition: 'cancel')]
    public function onTransition(TransitionEvent $event): void
    {
        $request = $event->getSubject();
        $reason = $event->getContext()['reason'] ?? null;
        if ($request instanceof PickupRequest) {
            $request->markCancelled(\is_string($reason) ? $reason : throw new \LogicException('A cancellation needs a reason.'), $this->clock->now());
        }
    }

    /**
     * @param CompletedEvent<object> $event
     */
    #[AsCompletedListener(workflow: 'pickup_request', transition: 'cancel')]
    public function onCompleted(CompletedEvent $event): void
    {
        $request = $event->getSubject();
        if (!$request instanceof PickupRequest) {
            return;
        }

        $this->refundRequester->request($request);
        $this->mailer->warnCollector($request);
    }
}
