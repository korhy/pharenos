<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\PickupRequest;
use App\Entity\StatusHistory;
use App\Entity\User;
use App\Enum\PickupStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Workflow\Attribute\AsCompletedListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * The single writer of `status_history`: one row per completed transition (ADR 0008).
 * The author is the signed-in user, null for automatic transitions (webhook, scheduler).
 */
final readonly class StatusHistoryListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param CompletedEvent<object> $event
     */
    #[AsCompletedListener(workflow: 'pickup_request')]
    public function onCompleted(CompletedEvent $event): void
    {
        $request = $event->getSubject();
        if (!$request instanceof PickupRequest) {
            return;
        }

        $transition = $event->getTransition();
        $from = $transition?->getFroms()[0] ?? null;
        $to = $transition?->getTos()[0] ?? null;
        if (null === $to) {
            return;
        }

        // References by id: the request or the signed-in user may come from another unit of work (a worker, a session).
        $user = $this->security->getUser();
        $this->entityManager->persist(new StatusHistory(
            $this->entityManager->getReference(PickupRequest::class, $request->getId()) ?? $request,
            $user instanceof User && null !== $user->getId() ? $this->entityManager->getReference(User::class, $user->getId()) : null,
            null === $from ? null : PickupStatus::from($from),
            PickupStatus::from($to),
            $this->clock->now(),
        ));
    }
}
