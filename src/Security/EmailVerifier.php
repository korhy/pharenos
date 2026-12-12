<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Sends the signed verification link and confirms it (symfonycasts/verify-email-bundle).
 *
 * The link carries the user id, so it works without being logged in (e.g. opened on another
 * device); the signature binds it to that id *and* the current email.
 */
final readonly class EmailVerifier
{
    public const string VERIFY_ROUTE = 'app_verify_email';

    public function __construct(
        private VerifyEmailHelperInterface $verifyEmailHelper,
        private MailerInterface $mailer,
        private UserRepository $userRepository,
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.mail_sender')]
        private string $mailSender,
    ) {
    }

    public function sendVerificationEmail(User $user): void
    {
        $userId = (string) $user->getId();
        $signature = $this->verifyEmailHelper->generateSignature(
            self::VERIFY_ROUTE,
            $userId,
            $user->getEmail(),
            ['id' => $userId],
        );

        $email = (new TemplatedEmail())
            ->from(new Address($this->mailSender, $this->translator->trans('app.name')))
            ->to(new Address($user->getEmail(), $user->getFullName()))
            ->subject($this->translator->trans('email.verify_email.subject'))
            ->htmlTemplate('emails/verify_email.html.twig')
            ->textTemplate('emails/verify_email.txt.twig')
            ->context([
                'first_name' => $user->getFirstName(),
                'signed_url' => $signature->getSignedUrl(),
            ]);

        $this->mailer->send($email);
    }

    /**
     * @throws VerifyEmailExceptionInterface when the link is invalid, expired or for another email
     */
    public function confirm(Request $request, User $user): void
    {
        $this->verifyEmailHelper->validateEmailConfirmationFromRequest($request, (string) $user->getId(), $user->getEmail());

        $user->markAsVerified();
        $this->userRepository->save($user);
    }
}
