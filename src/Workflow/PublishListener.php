<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\PickupRequest;
use App\PickupRequest\ReferenceGenerator;
use App\Repository\PickupItemRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Workflow\Attribute\AsCompletedListener;
use Symfony\Component\Workflow\Attribute\AsTransitionListener;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Event\TransitionEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Effects of `publish`: reference and publication date, then the receipt email (queued on Messenger).
 */
final readonly class PublishListener
{
    public function __construct(
        private ReferenceGenerator $referenceGenerator,
        private PickupItemRepository $pickupItems,
        private ClockInterface $clock,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.mail_sender')]
        private string $mailSender,
    ) {
    }

    /**
     * @param TransitionEvent<object> $event
     */
    #[AsTransitionListener(workflow: 'pickup_request', transition: 'publish')]
    public function onTransition(TransitionEvent $event): void
    {
        $request = $event->getSubject();
        if ($request instanceof PickupRequest) {
            $request->markPublished($this->referenceGenerator->generate(), $this->clock->now());
        }
    }

    /**
     * @param CompletedEvent<object> $event
     */
    #[AsCompletedListener(workflow: 'pickup_request', transition: 'publish')]
    public function onCompleted(CompletedEvent $event): void
    {
        $request = $event->getSubject();
        if (!$request instanceof PickupRequest) {
            return;
        }

        $requester = $request->getRequester();
        $this->mailer->send((new TemplatedEmail())
            ->from(new Address($this->mailSender, $this->translator->trans('app.name')))
            ->to(new Address($requester->getEmail(), $requester->getFullName()))
            ->subject($this->translator->trans('email.pickup_request_published.subject', ['%reference%' => $request->getReference()]))
            ->htmlTemplate('emails/pickup_request_published.html.twig')
            ->textTemplate('emails/pickup_request_published.txt.twig')
            ->context([
                'first_name' => $requester->getFirstName(),
                'request' => $request,
                'items' => $this->pickupItems->findByRequest($request),
                'payment' => $request->getPayment(),
            ]));
    }
}
