<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Payment;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PickupStatus;
use App\Payment\Exception\InactiveCategoryInDraft;
use App\Payment\Exception\IncompleteDraft;
use App\Payment\Exception\OpenRequestLimitReached;
use App\Payment\Exception\RequestNoLongerDraft;
use App\Pricing\PriceCalculator;
use App\Repository\PickupRequestRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Launches (or relaunches) the payment of a draft: checks it, freezes the prices and the amounts,
 * replaces any previous session and opens the hosted page. The request stays a draft: only the
 * verified webhook publishes it.
 */
final readonly class CheckoutStarter
{
    /** A requester may have at most this many open requests (CDC §7). */
    public const int OPEN_REQUEST_CAP = 5;

    public function __construct(
        private PickupRequestRepository $pickupRequests,
        private PaymentGatewayInterface $paymentGateway,
        private EntityManagerInterface $entityManager,
        private PriceCalculator $priceCalculator,
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire(param: 'app.platform_fee_percent')]
        private int $platformFeePercent,
    ) {
    }

    /**
     * Runs under a row lock on the request: two simultaneous checkouts are serialised, so the second one
     * replaces the first one's session instead of racing on the unique payment index or leaving an orphan session.
     *
     * @throws IncompleteDraft
     * @throws InactiveCategoryInDraft
     * @throws OpenRequestLimitReached
     * @throws RequestNoLongerDraft
     * @throws PaymentGatewayUnavailable
     */
    public function start(PickupRequest $draft, User $requester): CheckoutSession
    {
        $this->entityManager->beginTransaction();
        try {
            $this->entityManager->refresh($draft, LockMode::PESSIMISTIC_WRITE);
            $session = $this->launch($draft, $requester);
            $this->entityManager->commit();
        } catch (\Throwable $exception) {
            $this->entityManager->rollback();
            throw $exception;
        }

        return $session;
    }

    private function launch(PickupRequest $draft, User $requester): CheckoutSession
    {
        if (PickupStatus::Draft !== $draft->getStatus()) {
            throw new RequestNoLongerDraft();
        }
        $this->assertCanPay($draft, $requester);

        foreach ($draft->getItems() as $item) {
            $item->setUnitPriceCents($item->getDeviceCategory()->getPriceCents());
        }
        $total = $this->priceCalculator->itemsTotal($draft->getItems());
        $split = $this->priceCalculator->split($total, $this->platformFeePercent);

        $payment = $draft->getPayment();
        if (null === $payment) {
            $payment = new Payment($draft);
            $draft->attachPayment($payment);
            $this->entityManager->persist($payment);
        } elseif ($payment->isPaid()) {
            throw new \LogicException('The payment of this request is already paid.');
        }
        $payment->freezeAmounts($total, $split['fee'], $split['collector']);
        // The payment needs its id for the session metadata.
        $this->entityManager->flush();

        $previousSessionId = $payment->getCheckoutSessionId();
        if (null !== $previousSessionId) {
            // Throws if Stripe cannot confirm the expiry: the id is then kept and the whole checkout rolled back.
            $this->paymentGateway->expireCheckoutSession($previousSessionId);
            $payment->setCheckoutSessionId(null);
            $this->entityManager->flush();
        }

        $session = $this->paymentGateway->createCheckoutSession(new CheckoutRequest(
            lines: array_values(array_map(
                static fn ($item): CheckoutLine => new CheckoutLine($item->getLabel(), $item->getUnitPriceCents() ?? 0, $item->getQuantity()),
                $draft->getItems()->toArray(),
            )),
            clientReferenceId: (string) $draft->getId(),
            metadata: ['payment_id' => (string) $payment->getId()],
            customerEmail: $requester->getEmail(),
            successUrl: $this->urlGenerator->generate('app_pickup_request_payment_return', ['id' => $draft->getId()], UrlGeneratorInterface::ABSOLUTE_URL).'?session_id={CHECKOUT_SESSION_ID}',
            cancelUrl: $this->urlGenerator->generate('app_pickup_request_payment_cancel', ['id' => $draft->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
        ));

        $payment->setCheckoutSessionId($session->id);
        $this->entityManager->flush();

        return $session;
    }

    private function assertCanPay(PickupRequest $draft, User $requester): void
    {
        if ($draft->getItems()->isEmpty() || !$draft->isLocated() || $draft->getAvailabilitySlots()->isEmpty()) {
            throw new IncompleteDraft();
        }

        $inactive = $draft->getInactiveItemLabels();
        if ([] !== $inactive) {
            throw new InactiveCategoryInDraft($inactive);
        }

        if ($this->pickupRequests->countOpenByRequester($requester) >= self::OPEN_REQUEST_CAP) {
            throw new OpenRequestLimitReached();
        }
    }
}
