<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Enum\UserStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuses login to suspended and anonymized accounts (CDC §6, security.md).
 *
 * The check runs *after* the password is verified, so the account status is never revealed to
 * someone who does not know the password. An anonymized account answers like bad credentials.
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if (!$user instanceof User) {
            return;
        }

        match ($user->getStatus()) {
            UserStatus::Active => null,
            UserStatus::Suspended => throw new CustomUserMessageAccountStatusException('security.login.account_suspended'),
            UserStatus::Anonymized => throw new BadCredentialsException(),
        };
    }
}
