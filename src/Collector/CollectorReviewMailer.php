<?php

declare(strict_types=1);

namespace App\Collector;

use App\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells a candidate the decision on their profile. The context only holds scalars: the message is
 * queued.
 */
final readonly class CollectorReviewMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire(param: 'app.mail_sender')]
        private string $mailSender,
    ) {
    }

    public function sendApproved(User $user): void
    {
        $this->send($user, 'collector_approved');
    }

    public function sendRejected(User $user, string $reason): void
    {
        $this->send($user, 'collector_rejected', ['reason' => $reason]);
    }

    public function sendWithdrawn(User $user, string $reason): void
    {
        $this->send($user, 'collector_withdrawn', ['reason' => $reason]);
    }

    /**
     * @param array<string, string> $context
     */
    private function send(User $user, string $name, array $context = []): void
    {
        $this->mailer->send((new TemplatedEmail())
            ->from(new Address($this->mailSender, $this->translator->trans('app.name')))
            ->to(new Address($user->getEmail(), $user->getFullName()))
            ->subject($this->translator->trans('email.'.$name.'.subject'))
            ->htmlTemplate('emails/'.$name.'.html.twig')
            ->textTemplate('emails/'.$name.'.txt.twig')
            ->context($context + [
                'first_name' => $user->getFirstName(),
                'profile_url' => $this->urlGenerator->generate('app_collector_profile', referenceType: UrlGeneratorInterface::ABSOLUTE_URL),
            ]));
    }
}
