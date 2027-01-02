<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PickupStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Every access to a pickup request goes through here (CLAUDE.md rule 2). Collector and admin
 * attributes arrive with their features.
 *
 * @extends Voter<string, PickupRequest|User>
 */
final class PickupRequestVoter extends Voter
{
    public const string EDIT_DRAFT = 'EDIT_DRAFT';
    public const string PAY = 'PAY';
    public const string VIEW = 'VIEW';
    public const string CANCEL = 'CANCEL';
    /** Subject: the User who wants to compose a new request. */
    public const string CREATE = 'CREATE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::CREATE => $subject instanceof User,
            self::EDIT_DRAFT, self::PAY, self::VIEW, self::CANCEL => $subject instanceof PickupRequest,
            default => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        if ($subject instanceof User) {
            return self::CREATE === $attribute && $subject === $user && $user->isVerified();
        }

        if (!$this->isOwner($subject, $user)) {
            return false;
        }

        return match ($attribute) {
            self::VIEW => true,
            self::CANCEL => \in_array($subject->getStatus(), [PickupStatus::Published, PickupStatus::Accepted], true),
            self::EDIT_DRAFT, self::PAY => PickupStatus::Draft === $subject->getStatus(),
            default => false,
        };
    }

    private function isOwner(PickupRequest $request, User $user): bool
    {
        $userId = $user->getId();

        return null !== $userId && $request->getRequester()->getId() === $userId;
    }
}
