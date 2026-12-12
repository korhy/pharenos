<?php

declare(strict_types=1);

namespace App\Tests\Functional\Story;

use App\Entity\AdminActionLog;
use App\Entity\CollectionPoint;
use App\Entity\DeviceCategory;
use App\Enum\CollectionPointType;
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
}
