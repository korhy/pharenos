<?php

declare(strict_types=1);

namespace App\Controller;

use App\Payment\Exception\InvalidWebhookSignature;
use App\Payment\StripeWebhookParser;
use App\Payment\StripeWebhookReceiver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stripe webhook (payments-stripe.md): public, no CSRF (the signature is the authentication),
 * rate-limited before the signature is checked. It verifies, then delegates to the receiver.
 */
final class StripeWebhookController extends AbstractController
{
    #[Route('/webhook/stripe', name: 'app_stripe_webhook', methods: ['POST'])]
    public function __invoke(
        Request $request,
        RateLimiterFactoryInterface $stripeWebhookLimiter,
        StripeWebhookParser $parser,
        StripeWebhookReceiver $receiver,
    ): Response {
        if (!$stripeWebhookLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            return new Response('', Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $event = $parser->parse($request->getContent(), (string) $request->headers->get('Stripe-Signature', ''));
        } catch (InvalidWebhookSignature) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        $receiver->receive($event);

        return new Response('', Response::HTTP_OK);
    }
}
