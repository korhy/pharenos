<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Enum\CollectorStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, User|CollectorProfile>
 */
final class CollectorProfileVoter extends Voter
{
    /** Subject: the User who wants to become a collector. */
    public const string APPLY = 'COLLECTOR_APPLY';
    /** Subject: the CollectorProfile whose Stripe account is created or opened. */
    public const string MANAGE_PAYOUT_ACCOUNT = 'COLLECTOR_MANAGE_PAYOUT_ACCOUNT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return (self::APPLY === $attribute && $subject instanceof User)
            || (self::MANAGE_PAYOUT_ACCOUNT === $attribute && $subject instanceof CollectorProfile);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if ($subject instanceof CollectorProfile) {
            return $token->getUser() === $subject->getUser() && CollectorStatus::Rejected !== $subject->getStatus();
        }

        return $token->getUser() === $subject && $subject->isVerified();
    }
}
