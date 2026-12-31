<?php

declare(strict_types=1);

namespace App\Controller;

use App\Payment\Exception\InvalidWebhookSignature;
use App\Payment\StripeConnectWebhookParser;
use App\Payment\StripeConnectWebhookReceiver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stripe webhook of the « Connected accounts » scope (ADR 0009), public like StripeWebhookController:
 * the signature is the authentication.
 */
final class StripeConnectWebhookController extends AbstractController
{
    #[Route('/webhook/stripe/connect', name: 'app_stripe_connect_webhook', methods: ['POST'])]
    public function __invoke(
        Request $request,
        RateLimiterFactoryInterface $stripeConnectWebhookLimiter,
        StripeConnectWebhookParser $parser,
        StripeConnectWebhookReceiver $receiver,
    ): Response {
        if (!$stripeConnectWebhookLimiter->create($request->getClientIp())->consume()->isAccepted()) {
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
