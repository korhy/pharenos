<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Entity\AvailabilitySlot;
use App\Entity\DeviceCategory;
use App\Entity\PickupItem;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\ItemCondition;
use App\Geo\GeoPoint;
use App\Payment\CheckoutStarter;
use App\Payment\Exception\InactiveCategoryInDraft;
use App\Payment\Exception\IncompleteDraft;
use App\Payment\Exception\OpenRequestLimitReached;
use App\Payment\InMemoryPaymentGateway;
use App\Pricing\PriceCalculator;
use App\Repository\PickupRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The service is built with named arguments: pickupRequests, paymentGateway, entityManager,
 * priceCalculator, urlGenerator, platformFeePercent.
 */
final class CheckoutStarterTest extends TestCase
{
    /**
     * @return iterable<string, array{int}>
     */
    public static function openRequestsAtTheCapProvider(): iterable
    {
        yield 'five open requests' => [5];
        yield 'six open requests' => [6];
    }

    #[DataProvider('openRequestsAtTheCapProvider')]
    #[TestDox('U11: from 5 open requests the payment is refused, nothing is created, persisted or frozen')]
    public function testTheCapRefusesTheCheckout(int $openRequests): void
    {
        $gateway = new InMemoryPaymentGateway();
        $draft = self::completeDraft();

        try {
            self::starter($openRequests, $gateway)->start($draft, self::requester());
            self::fail('The checkout must be refused.');
        } catch (OpenRequestLimitReached) {
            self::assertSame([], $gateway->createdRequests());
            self::assertNull($draft->getPayment());
            self::assertNull(self::firstItem($draft)->getUnitPriceCents());
        }
    }

    #[TestDox('U11: with 4 open requests the session is created and the prices are frozen')]
    public function testFourOpenRequestsStillAllowTheCheckout(): void
    {
        $gateway = new InMemoryPaymentGateway();
        $draft = self::completeDraft();

        $session = self::starter(4, $gateway)->start($draft, self::requester());

        self::assertCount(1, $gateway->createdRequests());
        self::assertSame(1250, self::firstItem($draft)->getUnitPriceCents());
        self::assertStringStartsWith('cs_test_', $session->id);
    }

    #[TestDox('U12: a draft without address and slots is refused before any gateway call')]
    public function testAnIncompleteDraftIsRefused(): void
    {
        $gateway = new InMemoryPaymentGateway();
        $draft = new PickupRequest(self::requester(), new \DateTimeImmutable('2027-01-04 10:00:00'));
        $draft->addItem(self::item(self::category(true)));

        try {
            self::starter(0, $gateway)->start($draft, self::requester());
            self::fail('The checkout must be refused.');
        } catch (IncompleteDraft) {
            self::assertSame([], $gateway->createdRequests());
            self::assertNull(self::firstItem($draft)->getUnitPriceCents());
        }
    }

    #[TestDox('U12: a draft with an inactive category is refused before any gateway call')]
    public function testAnInactiveCategoryIsRefused(): void
    {
        $gateway = new InMemoryPaymentGateway();
        $draft = self::completeDraft(active: false);

        try {
            self::starter(0, $gateway)->start($draft, self::requester());
            self::fail('The checkout must be refused.');
        } catch (InactiveCategoryInDraft) {
            self::assertSame([], $gateway->createdRequests());
            self::assertNull(self::firstItem($draft)->getUnitPriceCents());
        }
    }

    private static function firstItem(PickupRequest $draft): PickupItem
    {
        $item = $draft->getItems()->first();
        self::assertInstanceOf(PickupItem::class, $item);

        return $item;
    }

    private static function starter(int $openRequests, InMemoryPaymentGateway $gateway): CheckoutStarter
    {
        $repository = self::createStub(PickupRequestRepository::class);
        $repository->method('countOpenByRequester')->willReturn($openRequests);
        $urls = self::createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('https://pharenos.test/requests/1/payment/return');

        return new CheckoutStarter(
            pickupRequests: $repository,
            paymentGateway: $gateway,
            entityManager: self::createStub(EntityManagerInterface::class),
            priceCalculator: new PriceCalculator(),
            urlGenerator: $urls,
            platformFeePercent: 20,
        );
    }

    private static function requester(): User
    {
        static $user = null;

        return $user ??= (new User(new \DateTimeImmutable('2026-01-01')))->setEmail('particulier@example.com')->markAsVerified();
    }

    private static function category(bool $active): DeviceCategory
    {
        return (new DeviceCategory())->setName('Ordinateur portable')->setPriceCents(1250)->setIsActive($active);
    }

    private static function item(DeviceCategory $category): PickupItem
    {
        return (new PickupItem())
            ->setDeviceCategory($category)
            ->setLabel('Portable')
            ->setQuantity(2)
            ->setCondition(ItemCondition::Working)
            ->setUnitPriceCents(null);
    }

    private static function completeDraft(bool $active = true): PickupRequest
    {
        $zone = new \DateTimeZone('Europe/Paris');
        $draft = new PickupRequest(self::requester(), new \DateTimeImmutable('2027-01-04 10:00:00', $zone));
        $draft->addItem(self::item(self::category($active)));
        $draft->setStreet('10 rue de la Paix')->setPostalCode('75002')->setCity('Paris')->locate(new GeoPoint(48.8698, 2.3317));
        $draft->addAvailabilitySlot((new AvailabilitySlot())
            ->setStartAt(new \DateTimeImmutable('2027-01-10 09:00', $zone))
            ->setEndAt(new \DateTimeImmutable('2027-01-10 12:00', $zone)));

        return $draft;
    }
}
