<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ProcessStripeEvent;
use App\Payment\PaymentConfirmer;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Idempotent: only a paid `checkout.session.completed` has an effect, and PaymentConfirmer ignores
 * a payment that is no longer pending.
 */
#[AsMessageHandler]
final readonly class ProcessStripeEventHandler
{
    public function __construct(
        private PaymentConfirmer $paymentConfirmer,
    ) {
    }

    public function __invoke(ProcessStripeEvent $message): void
    {
        if ('checkout.session.completed' !== $message->type || 'paid' !== $message->paymentStatus) {
            return;
        }

        $this->paymentConfirmer->confirmCheckoutSession($message->sessionId, $message->paymentIntentId);
    }
}
