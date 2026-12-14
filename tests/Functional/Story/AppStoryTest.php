<?php

declare(strict_types=1);

namespace App\Tests\Functional\Story;

use App\Entity\AdminActionLog;
use App\Entity\CollectionPoint;
use App\Entity\DeviceCategory;
use App\Entity\PickupRequest;
use App\Enum\CollectionPointType;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Pricing\PriceCalculator;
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
}
