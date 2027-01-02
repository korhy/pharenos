<?php

declare(strict_types=1);

namespace App\Tests\Functional\Story;

use App\Entity\AdminActionLog;
use App\Entity\CollectionPoint;
use App\Entity\DeviceCategory;
use App\Entity\PickupRequest;
use App\Enum\CollectionPointType;
use App\Enum\CollectorStatus;
use App\Enum\PaymentStatus;
use App\Enum\PayoutAccountStatus;
use App\Enum\PickupStatus;
use App\Pricing\PriceCalculator;
use App\Repository\CollectorProfileRepository;
use App\Repository\StatusHistoryRepository;
use App\Repository\UserRepository;
use App\Story\AppStory;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class AppStoryTest extends KernelTestCase
{
    use Factories;

    #[TestDox('F50: the demo dataset has bulky and inactive categories, every point type, and no log entry')]
    public function testTheDemoDatasetCoversTheReferentials(): void
    {
        self::bootKernel();

        AppStory::load();

        $em = static::getContainer()->get('doctrine')->getManager();
        $categories = $em->getRepository(DeviceCategory::class)->findAll();
        self::assertNotEmpty(array_filter($categories, static fn (DeviceCategory $c): bool => $c->isBulky()));
        self::assertNotEmpty(array_filter($categories, static fn (DeviceCategory $c): bool => !$c->isActive()));
        $points = $em->getRepository(CollectionPoint::class)->findAll();
        foreach (CollectionPointType::cases() as $type) {
            self::assertNotEmpty(array_filter($points, static fn (CollectionPoint $p): bool => $p->getType() === $type), $type->value);
        }
        foreach ($points as $point) {
            self::assertNotEmpty($point->getAcceptedCategories()->toArray(), (string) $point->getName());
        }
        self::assertSame(0, $em->getRepository(AdminActionLog::class)->count([]));
    }

    #[TestDox('F51: the demo dataset has a draft and two published requests whose payment is paid and consistent')]
    public function testTheDemoDatasetHasADraftAndPaidPublishedRequests(): void
    {
        self::bootKernel();

        AppStory::load();

        $em = static::getContainer()->get('doctrine')->getManager();
        $repository = $em->getRepository(PickupRequest::class);
        $drafts = $repository->findBy(['status' => PickupStatus::Draft]);
        self::assertNotEmpty($drafts);
        foreach ($drafts as $draft) {
            self::assertNull($draft->getReference());
            foreach ($draft->getItems() as $item) {
                self::assertNull($item->getUnitPriceCents());
            }
        }
        $published = $repository->findBy(['status' => PickupStatus::Published]);
        self::assertGreaterThanOrEqual(2, \count($published));
        $calculator = new PriceCalculator();
        foreach ($published as $request) {
            self::assertNotNull($request->getReference());
            self::assertNotNull($request->getPublishedAt());
            self::assertNotEmpty($request->getItems()->toArray());
            foreach ($request->getItems() as $item) {
                self::assertNotNull($item->getUnitPriceCents());
            }
            $payment = $request->getPayment();
            self::assertNotNull($payment);
            self::assertSame(PaymentStatus::Paid, $payment->getStatus());
            $total = $calculator->itemsTotal($request->getItems());
            $split = $calculator->split($total, 20);
            self::assertSame([$total, $split['fee'], $split['collector']], [$payment->getAmountCents(), $payment->getPlatformFeeCents(), $payment->getCollectorAmountCents()]);
        }
    }

    #[TestDox('008 F30: the demo dataset has a cancelled and refunded request, and its two published requests stay paid')]
    public function testTheDemoDatasetHasACancelledAndRefundedRequest(): void
    {
        self::bootKernel();

        AppStory::load();

        $em = static::getContainer()->get('doctrine')->getManager();
        $em->clear();
        $repository = $em->getRepository(PickupRequest::class);
        $cancelled = $repository->findOneBy(['reference' => 'PH-DEMO0003']);
        self::assertNotNull($cancelled);
        self::assertSame(PickupStatus::Cancelled, $cancelled->getStatus());
        self::assertNotEmpty($cancelled->getCancelReason());
        self::assertNotNull($cancelled->getCancelledAt());
        $history = static::getContainer()->get(StatusHistoryRepository::class)->findForRequest($cancelled);
        self::assertNotEmpty($history);
        self::assertSame(PickupStatus::Cancelled, $history[\count($history) - 1]->getToStatus());
        $payment = $cancelled->getPayment();
        self::assertNotNull($payment);
        self::assertSame(PaymentStatus::Refunded, $payment->getStatus());
        self::assertNotEmpty($payment->getPaymentIntentId());
        self::assertNotEmpty($payment->getRefundId());
        foreach (['PH-DEMO0001', 'PH-DEMO0002'] as $reference) {
            $published = $repository->findOneBy(['reference' => $reference]);
            self::assertSame(PickupStatus::Published, $published?->getStatus(), $reference);
            self::assertSame(PaymentStatus::Paid, $published->getPayment()?->getStatus(), $reference);
        }
    }

    #[TestDox('F23: the demo dataset has an approved collector and a pending application without the collector role')]
    public function testTheDemoDatasetHasAnApprovedCollectorAndAPendingApplication(): void
    {
        self::bootKernel();

        AppStory::load();

        $users = static::getContainer()->get(UserRepository::class);
        $profiles = static::getContainer()->get(CollectorProfileRepository::class);
        $collector = $users->findOneBy(['email' => 'collecteur@pharenos.test']);
        $applicant = $users->findOneBy(['email' => 'candidat@pharenos.test']);
        self::assertNotNull($collector);
        self::assertNotNull($applicant);
        self::assertSame(CollectorStatus::Approved, $profiles->findOneByUser($collector)?->getStatus());
        self::assertSame(CollectorStatus::Pending, $profiles->findOneByUser($applicant)?->getStatus());
        self::assertNotContains('ROLE_COLLECTOR', $applicant->getRoles());
    }

    #[TestDox('007 F24: the demo dataset has a validated, two pending and a rejected profile, and no log entry')]
    public function testTheDemoDatasetCoversTheCollectorReview(): void
    {
        self::bootKernel();

        AppStory::load();

        $users = static::getContainer()->get(UserRepository::class);
        $profiles = static::getContainer()->get(CollectorProfileRepository::class);
        $states = [];
        foreach (['collecteur', 'candidat', 'candidat-pret', 'refuse'] as $name) {
            $user = $users->findOneBy(['email' => $name.'@pharenos.test']);
            self::assertNotNull($user, $name);
            $profile = $profiles->findOneByUser($user);
            self::assertNotNull($profile, $name);
            $states[$name] = [$profile->getStatus(), $profile->getPayoutAccountStatus()];
        }
        self::assertSame([CollectorStatus::Approved, PayoutAccountStatus::Ready], $states['collecteur']);
        self::assertSame([CollectorStatus::Pending, PayoutAccountStatus::NotCreated], $states['candidat']);
        self::assertSame([CollectorStatus::Pending, PayoutAccountStatus::Ready], $states['candidat-pret']);
        self::assertSame(CollectorStatus::Rejected, $states['refuse'][0]);
        $collector = $users->findOneBy(['email' => 'collecteur@pharenos.test']);
        $refused = $users->findOneBy(['email' => 'refuse@pharenos.test']);
        self::assertNotNull($collector);
        self::assertNotNull($refused);
        $validated = $profiles->findOneByUser($collector);
        self::assertSame('admin@pharenos.test', $validated?->getValidatedBy()?->getEmail());
        self::assertNotNull($validated->getValidatedAt());
        self::assertNotEmpty($profiles->findOneByUser($refused)?->getRejectionReason());
        self::assertSame(0, static::getContainer()->get('doctrine')->getManager()->getRepository(AdminActionLog::class)->count([]));
    }
}
