<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Enum\PickupStatus;
use App\Factory\PickupRequestFactory;
use App\Factory\UserFactory;
use App\Repository\PickupRequestRepository;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class PickupRequestRepositoryTest extends KernelTestCase
{
    use Factories;

    #[TestDox('F50: only published, accepted, collected and deposited requests of the requester are open')]
    public function testCountOpenByRequester(): void
    {
        self::bootKernel();
        $requester = UserFactory::createOne();
        foreach (PickupStatus::cases() as $status) {
            PickupRequestFactory::createOne(['requester' => $requester, 'status' => $status]);
        }
        $other = UserFactory::createOne();
        PickupRequestFactory::createMany(2, ['requester' => $other, 'status' => PickupStatus::Published]);

        $repository = static::getContainer()->get(PickupRequestRepository::class);

        self::assertSame(4, $repository->countOpenByRequester($requester));
        self::assertSame(2, $repository->countOpenByRequester($other));
    }
}
