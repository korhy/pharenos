<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\EmailVerifier;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Creates a particulier account from the sign-up form (CDC §7.I.C): hashes the password, saves the
 * account (unverified) and sends the verification email.
 */
final readonly class UserRegistrar
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher,
        private UserRepository $userRepository,
        private EmailVerifier $emailVerifier,
    ) {
    }

    public function register(User $user, string $plainPassword): void
    {
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $user->setRoles([]);

        $this->userRepository->save($user);
        $this->emailVerifier->sendVerificationEmail($user);
    }

    /**
     * Admin accounts are created from the console only (CDC §6), already verified.
     */
    public function createAdmin(User $user, string $plainPassword): void
    {
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $user->setRoles(['ROLE_ADMIN']);
        $user->markAsVerified();

        $this->userRepository->save($user);
    }
}
