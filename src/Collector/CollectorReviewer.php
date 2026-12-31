<?php

declare(strict_types=1);

namespace App\Collector;

use App\Collector\Exception\PayoutAccountNotReady;
use App\Collector\Exception\ReviewNotAllowed;
use App\Entity\AdminActionLog;
use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Enum\AdminAction;
use App\Enum\CollectorStatus;
use App\Enum\PayoutAccountStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Decisions of an administrator on a collector profile (CDC §7.IV.C). Each one is taken on the
 * locked, up to date rows, logged (ADR 0007) and emailed to the candidate in one transaction: the
 * message is queued on the same connection, so all three are kept, or none.
 */
final readonly class CollectorReviewer
{
    private const string ROLE = 'ROLE_COLLECTOR';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CollectorReviewMailer $mailer,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ReviewNotAllowed
     * @throws PayoutAccountNotReady
     */
    public function approve(CollectorProfile $profile, User $admin): void
    {
        $this->decide(AdminAction::Approved, $profile, $admin, null);
    }

    /**
     * @throws ReviewNotAllowed
     */
    public function reject(CollectorProfile $profile, User $admin, string $reason): void
    {
        $this->decide(AdminAction::Rejected, $profile, $admin, $reason);
    }

    /**
     * @throws ReviewNotAllowed
     */
    public function withdraw(CollectorProfile $profile, User $admin, string $reason): void
    {
        $this->decide(AdminAction::Withdrawn, $profile, $admin, $reason);
    }

    /** Whether the status of the profile allows the decision. */
    public function isPossible(AdminAction $decision, CollectorProfile $profile): bool
    {
        $required = match ($decision) {
            AdminAction::Approved, AdminAction::Rejected => CollectorStatus::Pending,
            AdminAction::Withdrawn => CollectorStatus::Approved,
            default => throw new \LogicException('Not a decision on a collector profile.'),
        };

        return $required === $profile->getStatus();
    }

    private function decide(AdminAction $decision, CollectorProfile $profile, User $admin, ?string $reason): void
    {
        $this->entityManager->wrapInTransaction(function () use ($decision, $profile, $admin, $reason): void {
            // Two decisions at the same time, or a webhook: the second one waits, then reads the result.
            $this->entityManager->refresh($profile, LockMode::PESSIMISTIC_WRITE);
            if (!$this->isPossible($decision, $profile)) {
                throw new ReviewNotAllowed('The status of the profile does not allow this decision.');
            }
            if (AdminAction::Approved === $decision && PayoutAccountStatus::Ready !== $profile->getPayoutAccountStatus()) {
                throw new PayoutAccountNotReady('The payout account is not ready.');
            }

            $user = $profile->getUser();
            $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $previousStatus = $profile->getStatus();
            $now = $this->clock->now();

            if (null === $reason) {
                $profile->approve($admin, $now);
                $user->grantRole(self::ROLE);
            } else {
                $profile->reject($reason);
                $user->revokeRole(self::ROLE);
            }

            $changes = ['status' => ['old' => $previousStatus->value, 'new' => $profile->getStatus()->value]];
            if (null !== $reason) {
                $changes['rejectionReason'] = ['old' => null, 'new' => $reason];
            }
            $this->entityManager->persist(new AdminActionLog(
                $admin,
                $decision,
                'CollectorProfile',
                $profile->getId() ?? throw new \LogicException('The profile is not saved.'),
                $changes,
                $now,
            ));

            // Last: once every check has passed.
            match ($decision) {
                AdminAction::Approved => $this->mailer->sendApproved($user),
                AdminAction::Rejected => $this->mailer->sendRejected($user, (string) $reason),
                AdminAction::Withdrawn => $this->mailer->sendWithdrawn($user, (string) $reason),
                default => throw new \LogicException('Not a decision on a collector profile.'),
            };
        });
    }
}
