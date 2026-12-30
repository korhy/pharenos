<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, User>
 */
final class CollectorProfileVoter extends Voter
{
    /** Subject: the User who wants to become a collector. */
    public const string APPLY = 'COLLECTOR_APPLY';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::APPLY === $attribute && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $token->getUser() === $subject && $subject->isVerified();
    }
}
