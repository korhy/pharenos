<?php

declare(strict_types=1);

namespace App\PickupRequest;

use App\Entity\PickupRequest;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Warns the collector of a cancelled request. Only the reference and the city: neither the reason nor
 * the address. The context only holds scalars: the message is queued.
 */
final readonly class CancellationMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.mail_sender')]
        private string $mailSender,
    ) {
    }

    public function warnCollector(PickupRequest $request): void
    {
        $collector = $request->getCollector();
        if (null === $collector) {
            return;
        }

        $this->mailer->send((new TemplatedEmail())
            ->from(new Address($this->mailSender, $this->translator->trans('app.name')))
            ->to(new Address($collector->getEmail(), $collector->getFullName()))
            ->subject($this->translator->trans('email.pickup_request_cancelled.subject', ['%reference%' => $request->getReference()]))
            ->htmlTemplate('emails/pickup_request_cancelled.html.twig')
            ->textTemplate('emails/pickup_request_cancelled.txt.twig')
            ->context([
                'first_name' => $collector->getFirstName(),
                'reference' => $request->getReference(),
                'city' => $request->getCity(),
            ]));
    }
}
