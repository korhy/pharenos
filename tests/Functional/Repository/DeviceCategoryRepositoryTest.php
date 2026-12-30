<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Factory\DeviceCategoryFactory;
use App\Factory\PickupItemFactory;
use App\Factory\PickupRequestFactory;
use App\Factory\UserFactory;
use App\Repository\DeviceCategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

final class DeviceCategoryRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;

    #[TestDox('F6: the categories used by the requester, distinct, sorted by name, deactivated ones included')]
    public function testFindUsedByRequester(): void
    {
        self::bootKernel();
        $a = UserFactory::createOne();
        $b = UserFactory::createOne();
        $screen = DeviceCategoryFactory::createOne(['name' => 'Écran']);
        $oldTv = DeviceCategoryFactory::createOne(['name' => 'Ancienne TV']);
        $printer = DeviceCategoryFactory::createOne(['name' => 'Imprimante']);
        DeviceCategoryFactory::createOne(['name' => 'Tablette']);
        foreach ([1, 2] as $_) {
            $request = PickupRequestFactory::createOne(['requester' => $a]);
            PickupItemFactory::createOne(['pickupRequest' => $request, 'deviceCategory' => $screen]);
        }
        PickupItemFactory::createOne([
            'pickupRequest' => PickupRequestFactory::createOne(['requester' => $a]),
            'deviceCategory' => $oldTv,
        ]);
        PickupItemFactory::createOne([
            'pickupRequest' => PickupRequestFactory::createOne(['requester' => $b]),
            'deviceCategory' => $printer,
        ]);
        $oldTv->setIsActive(false);
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $result = static::getContainer()->get(DeviceCategoryRepository::class)->findUsedByRequester($a);

        self::assertSame(['Ancienne TV', 'Écran'], array_map(static fn ($category): string => $category->getName(), $result));
    }
}
