<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordToken;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * « Mot de passe oublié » (CDC §7.I.E): single-use link valid for 1 hour.
 */
final readonly class PasswordResetter
{
    public function __construct(
        private ResetPasswordHelperInterface $resetPasswordHelper,
        private UserRepository $userRepository,
        private UserPasswordHasherInterface $passwordHasher,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.mail_sender')]
        private string $mailSender,
    ) {
    }

    /**
     * Emails a reset link when the address belongs to an active account.
     *
     * Returns null for an unknown, inactive or throttled account: the caller must answer exactly
     * the same way in every case, so the page never reveals whether an account exists.
     */
    public function sendResetLink(string $email): ?ResetPasswordToken
    {
        $user = $this->userRepository->findOneByEmail($email);
        if (null === $user || UserStatus::Active !== $user->getStatus()) {
            return null;
        }

        try {
            $resetToken = $this->resetPasswordHelper->generateResetToken($user);
        } catch (ResetPasswordExceptionInterface) {
            return null;
        }

        $this->mailer->send((new TemplatedEmail())
            ->from(new Address($this->mailSender, $this->translator->trans('app.name')))
            ->to(new Address($user->getEmail(), $user->getFullName()))
            ->subject($this->translator->trans('email.reset_password.subject'))
            ->htmlTemplate('emails/reset_password.html.twig')
            ->textTemplate('emails/reset_password.txt.twig')
            ->context([
                'first_name' => $user->getFirstName(),
                'reset_token' => $resetToken,
            ]));

        return $resetToken;
    }

    /**
     * @throws ResetPasswordExceptionInterface when the token is unknown, already used or expired
     */
    public function findUserByToken(string $token): User
    {
        $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        if (!$user instanceof User) {
            throw new \LogicException(\sprintf('Expected an instance of "%s".', User::class));
        }

        return $user;
    }

    /**
     * Burns the token first, so the link can never be used twice, then saves the new password.
     */
    public function resetPassword(string $token, User $user, string $plainPassword): void
    {
        $this->resetPasswordHelper->removeResetRequest($token);

        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $this->userRepository->save($user);
    }
}
