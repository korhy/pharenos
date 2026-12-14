<?php

declare(strict_types=1);

namespace App\PickupRequest;

use App\Dto\ItemsData;
use App\Dto\LocationData;
use App\Entity\AvailabilitySlot;
use App\Entity\PickupItem;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PickupStatus;
use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;
use App\Geo\Geocoder;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentGatewayUnavailable;
use App\PickupRequest\Exception\DraftNoLongerEditable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Writes the steps of a draft from validated DTOs. A refused step never reaches here, and a
 * failing geocoding writes nothing (FR-5).
 */
final readonly class PickupRequestDraftEditor
{
    public const string STEP_ITEMS = 'items';
    public const string STEP_LOCATION = 'location';
    public const string STEP_SUMMARY = 'summary';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private Geocoder $geocoder,
        private ClockInterface $clock,
        private PaymentGatewayInterface $paymentGateway,
    ) {
    }

    public function createFromItems(User $requester, ItemsData $data): PickupRequest
    {
        $request = new PickupRequest($requester, $this->clock->now());
        $this->replaceItems($request, $data);
        $this->entityManager->persist($request);
        $this->entityManager->flush();

        return $request;
    }

    /**
     * @throws DraftNoLongerEditable     the request was published meanwhile
     * @throws PaymentGatewayUnavailable the pending Stripe session could not be expired; the draft is untouched
     */
    public function updateItems(PickupRequest $request, ItemsData $data): void
    {
        $this->writeLocked($request, function () use ($request, $data): void {
            $this->replaceItems($request, $data);
        });
    }

    /**
     * @throws AddressNotFound           the address is not recognised; the draft is untouched
     * @throws GeocodingUnavailable      the geocoding service failed; the draft is untouched
     * @throws DraftNoLongerEditable     the request was published meanwhile
     * @throws PaymentGatewayUnavailable the pending Stripe session could not be expired; the draft is untouched
     */
    public function updateLocation(PickupRequest $request, LocationData $data): void
    {
        $point = $this->geocoder->geocode($data->street, $data->postalCode, $data->city);

        $this->writeLocked($request, function () use ($request, $data, $point): void {
            $request
                ->setStreet($data->street)
                ->setPostalCode($data->postalCode)
                ->setCity($data->city)
                ->locate($point)
                ->setAccessInfo($this->nullIfBlank($data->accessInfo))
                ->setContactPhone($this->nullIfBlank($data->contactPhone))
                ->setComment($this->nullIfBlank($data->comment));

            foreach ($request->getAvailabilitySlots()->toArray() as $slot) {
                $request->removeAvailabilitySlot($slot);
            }
            foreach ($data->slots as $slotData) {
                $start = $slotData->startAt();
                $end = $slotData->endAt();
                if (null === $start || null === $end) {
                    continue;
                }
                $request->addAvailabilitySlot((new AvailabilitySlot())->setStartAt($start)->setEndAt($end));
            }
        });
    }

    /**
     * The step where a draft was left: « Reprendre » links there.
     */
    public function currentStep(PickupRequest $request): string
    {
        if ($request->getItems()->isEmpty()) {
            return self::STEP_ITEMS;
        }

        if (!$request->isLocated() || $request->getAvailabilitySlots()->isEmpty()) {
            return self::STEP_LOCATION;
        }

        return self::STEP_SUMMARY;
    }

    /**
     * Writes under a row lock, so a webhook publishing the request at the same moment cannot interleave:
     * the status is re-read, the pending payment is invalidated, then the change is flushed. Nothing is
     * written if the session cannot be expired.
     *
     * @param \Closure(): void $mutate
     */
    private function writeLocked(PickupRequest $request, \Closure $mutate): void
    {
        $this->entityManager->beginTransaction();
        try {
            $this->entityManager->refresh($request, LockMode::PESSIMISTIC_WRITE);
            if (PickupStatus::Draft !== $request->getStatus()) {
                throw new DraftNoLongerEditable();
            }
            $this->invalidatePendingPayment($request);
            $mutate();
            $this->entityManager->flush();
            $this->entityManager->commit();
        } catch (\Throwable $exception) {
            $this->entityManager->rollback();
            throw $exception;
        }
    }

    /**
     * A saved step changes what the pending Stripe session shows: expire it and forget it, so a late
     * webhook for it publishes nothing and the next checkout opens a new session at current prices (FR-19).
     */
    private function invalidatePendingPayment(PickupRequest $request): void
    {
        $payment = $request->getPayment();
        $sessionId = $payment?->getCheckoutSessionId();
        if (null === $payment || null === $sessionId || $payment->isPaid()) {
            return;
        }

        $this->paymentGateway->expireCheckoutSession($sessionId);
        $payment->setCheckoutSessionId(null);
    }

    private function replaceItems(PickupRequest $request, ItemsData $data): void
    {
        foreach ($request->getItems()->toArray() as $item) {
            $request->removeItem($item);
        }
        foreach ($data->items as $itemData) {
            if (null === $itemData->category || null === $itemData->quantity || null === $itemData->condition) {
                continue;
            }
            $request->addItem((new PickupItem())
                ->setDeviceCategory($itemData->category)
                ->setLabel($itemData->label)
                ->setQuantity($itemData->quantity)
                ->setCondition($itemData->condition)
                ->setUnitPriceCents(null));
        }
    }

    private function nullIfBlank(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
