<?php

declare(strict_types=1);

namespace App\PickupRequest;

use App\Entity\PickupRequest;
use App\PickupRequest\Exception\CancellationNotAllowed;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applies `cancel` to the locked, up to date request. Its effects (CancelListener, history) are
 * queued on the same connection: all are kept, or none.
 */
final readonly class PickupRequestCanceller
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkflowInterface $pickupRequestStateMachine,
    ) {
    }

    /**
     * @throws CancellationNotAllowed
     */
    public function cancel(PickupRequest $request, string $reason): void
    {
        $cancelled = $this->entityManager->wrapInTransaction(function () use ($request, $reason): bool {
            // A second submission, or a collector acting at the same moment: wait, then read the result.
            $this->entityManager->refresh($request, LockMode::PESSIMISTIC_WRITE);
            if (!$this->pickupRequestStateMachine->can($request, 'cancel')) {
                return false;
            }
            $this->pickupRequestStateMachine->apply($request, 'cancel', ['reason' => $reason]);

            return true;
        });

        // Thrown outside the transaction: an exception inside would close the entity manager.
        if (!$cancelled) {
            throw new CancellationNotAllowed('The status of the request does not allow its cancellation.');
        }
    }
}
