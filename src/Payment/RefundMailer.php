<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Payment;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Emails about a refund. The context only holds scalars: the message is queued.
 */
final readonly class RefundMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire(param: 'app.mail_sender')]
        private string $mailSender,
        #[Autowire(param: 'app.support_email')]
        private string $supportEmail,
    ) {
    }

    public function sendRefunded(Payment $payment): void
    {
        $request = $payment->getPickupRequest();
        $requester = $request->getRequester();

        $this->send(
            new Address($requester->getEmail(), $requester->getFullName()),
            'pickup_request_refunded',
            (string) $request->getReference(),
            [
                'first_name' => $requester->getFirstName(),
                'amount_cents' => $payment->getAmountCents(),
                'request_url' => $this->urlGenerator->generate('app_pickup_request_show', ['id' => $request->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            ],
        );
    }

    /** To the support address. No personal data: the reference and the Stripe ids are enough to act. */
    public function sendFailureAlert(Payment $payment): void
    {
        $this->send(
            new Address($this->supportEmail),
            'refund_failed_alert',
            (string) $payment->getPickupRequest()->getReference(),
            [
                'amount_cents' => $payment->getAmountCents(),
                'payment_intent_id' => $payment->getPaymentIntentId(),
                'refund_id' => $payment->getRefundId(),
            ],
        );
    }

    /**
     * @param array<string, int|string|null> $context
     */
    private function send(Address $to, string $name, string $reference, array $context): void
    {
        $this->mailer->send((new TemplatedEmail())
            ->from(new Address($this->mailSender, $this->translator->trans('app.name')))
            ->to($to)
            ->subject($this->translator->trans('email.'.$name.'.subject', ['%reference%' => $reference]))
            ->htmlTemplate('emails/'.$name.'.html.twig')
            ->textTemplate('emails/'.$name.'.txt.twig')
            ->context($context + ['reference' => $reference]));
    }
}
