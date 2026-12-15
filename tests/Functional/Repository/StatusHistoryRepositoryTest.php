<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Enum\PickupStatus;
use App\Factory\PickupRequestFactory;
use App\Repository\StatusHistoryRepository;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

final class StatusHistoryRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PickupRequestTestTrait;

    #[TestDox('F7: the history of a request, ordered by date then id, without the rows of another request')]
    public function testFindForRequest(): void
    {
        self::bootKernel();
        $r1 = PickupRequestFactory::createOne();
        $r2 = PickupRequestFactory::createOne();
        $late = self::historyRow($r1, PickupStatus::Published, PickupStatus::Accepted, '2027-01-07 10:00:00');
        $early = self::historyRow($r1, PickupStatus::Draft, PickupStatus::Published, '2027-01-05 10:00:00');
        $earlyTwin = self::historyRow($r1, PickupStatus::Draft, PickupStatus::Published, '2027-01-05 10:00:00');
        self::historyRow($r2, PickupStatus::Draft, PickupStatus::Published, '2027-01-05 09:00:00');
        self::historyRow($r2, PickupStatus::Published, PickupStatus::Cancelled, '2027-01-06 09:00:00');
        self::entityManager()->clear();

        $result = static::getContainer()->get(StatusHistoryRepository::class)->findForRequest(self::reloadRequest($r1->getId()));

        self::assertSame([$early->getId(), $earlyTwin->getId(), $late->getId()], array_map(static fn ($row): ?int => $row->getId(), $result));
    }
}
