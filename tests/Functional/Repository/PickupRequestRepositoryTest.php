<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Dto\PickupRequestFilter;
use App\Entity\DeviceCategory;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PickupStatus;
use App\Factory\DeviceCategoryFactory;
use App\Factory\PickupItemFactory;
use App\Factory\PickupRequestFactory;
use App\Factory\UserFactory;
use App\Repository\PickupRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

final class PickupRequestRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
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

    #[TestDox('F1: the list holds every request of the requester, all statuses, newest first, none of another user')]
    public function testRequesterListIsBoundedAndSorted(): void
    {
        self::bootKernel();
        $a = UserFactory::createOne();
        $b = UserFactory::createOne();
        $oldest = self::requestAt($a, '2027-01-01 10:00:00', PickupStatus::Draft);
        $third = self::requestAt($a, '2027-01-03 10:00:00', PickupStatus::Closed);
        $newest = self::requestAt($a, '2027-01-04 09:00:00', PickupStatus::Cancelled);
        $second = self::requestAt($a, '2027-01-02 10:00:00', PickupStatus::Published);
        self::requestAt($b, '2027-01-02 12:00:00', PickupStatus::Published);
        self::requestAt($b, '2027-01-03 12:00:00', PickupStatus::Published);

        $result = $this->list($a, new PickupRequestFilter());

        self::assertSame([$newest->getId(), $third->getId(), $second->getId(), $oldest->getId()], $result);
    }

    #[TestDox('F1: two requests created at the same instant are sorted by descending id')]
    public function testSameCreationDateIsSortedByDescendingId(): void
    {
        self::bootKernel();
        $a = UserFactory::createOne();
        $first = self::requestAt($a, '2027-01-02 10:00:00', PickupStatus::Published);
        $second = self::requestAt($a, '2027-01-02 10:00:00', PickupStatus::Published);

        self::assertSame([$second->getId(), $first->getId()], $this->list($a, new PickupRequestFilter()));
    }

    #[DataProvider('statuses')]
    #[TestDox('F2: the status filter keeps only the requests of that status')]
    public function testStatusFilter(PickupStatus $status, int $expectedCount): void
    {
        self::bootKernel();
        $a = UserFactory::createOne();
        $b = UserFactory::createOne();
        self::requestAt($a, '2027-01-01 10:00:00', PickupStatus::Draft);
        self::requestAt($a, '2027-01-02 10:00:00', PickupStatus::Published);
        self::requestAt($a, '2027-01-03 10:00:00', PickupStatus::Published);
        self::requestAt($a, '2027-01-04 10:00:00', PickupStatus::Cancelled);
        self::requestAt($b, '2027-01-04 10:00:00', $status);
        $filter = new PickupRequestFilter();
        $filter->status = $status;

        $result = $this->list($a, $filter);

        self::assertCount($expectedCount, $result);
        foreach ($result as $id) {
            self::assertSame($status, self::entityManager()->find(PickupRequest::class, $id)?->getStatus());
        }
    }

    /**
     * @return iterable<string, array{PickupStatus, int}>
     */
    public static function statuses(): iterable
    {
        yield 'draft' => [PickupStatus::Draft, 1];
        yield 'published' => [PickupStatus::Published, 2];
        yield 'cancelled' => [PickupStatus::Cancelled, 1];
        yield 'closed (none)' => [PickupStatus::Closed, 0];
    }

    #[TestDox('F3: the date filter is inclusive, in calendar days of Paris time')]
    public function testDateFilterIsInclusiveInParisDays(): void
    {
        self::bootKernel();
        $a = UserFactory::createOne();
        $before = self::requestAt($a, '2027-01-04 23:59:59', PickupStatus::Published);
        $dayStart = self::requestAt($a, '2027-01-05 00:00:00', PickupStatus::Published);
        $dayEnd = self::requestAt($a, '2027-01-05 23:30:00', PickupStatus::Published);
        $after = self::requestAt($a, '2027-01-06 00:00:00', PickupStatus::Published);
        $day = new \DateTimeImmutable('2027-01-05', new \DateTimeZone('Europe/Paris'));

        $both = new PickupRequestFilter();
        $both->createdFrom = $day;
        $both->createdTo = $day;
        $fromOnly = new PickupRequestFilter();
        $fromOnly->createdFrom = $day;
        $toOnly = new PickupRequestFilter();
        $toOnly->createdTo = $day;

        self::assertEqualsCanonicalizing([$dayStart->getId(), $dayEnd->getId()], $this->list($a, $both));
        self::assertEqualsCanonicalizing([$dayStart->getId(), $dayEnd->getId(), $after->getId()], $this->list($a, $fromOnly));
        self::assertEqualsCanonicalizing([$before->getId(), $dayStart->getId(), $dayEnd->getId()], $this->list($a, $toOnly));
    }

    #[TestDox('F4: the category filter keeps requests holding at least one item of it, each once')]
    public function testCategoryFilter(): void
    {
        self::bootKernel();
        $a = UserFactory::createOne();
        $laptop = DeviceCategoryFactory::createOne(['name' => 'Ordinateur portable']);
        $screen = DeviceCategoryFactory::createOne(['name' => 'Écran']);
        $oldTv = DeviceCategoryFactory::createOne(['name' => 'Ancienne TV']);
        $r1 = self::requestAt($a, '2027-01-01 10:00:00', PickupStatus::Published);
        self::itemOf($r1, $laptop);
        self::itemOf($r1, $laptop);
        self::itemOf($r1, $screen);
        $r2 = self::requestAt($a, '2027-01-02 10:00:00', PickupStatus::Published);
        self::itemOf($r2, $screen);
        $r3 = self::requestAt($a, '2027-01-03 10:00:00', PickupStatus::Published);
        self::itemOf($r3, $oldTv);
        $oldTv->setIsActive(false);
        self::entityManager()->flush();

        self::assertSame([$r1->getId()], $this->list($a, self::categoryFilter($laptop)));
        self::assertSame([$r2->getId(), $r1->getId()], $this->list($a, self::categoryFilter($screen)));
        self::assertSame([$r3->getId()], $this->list($a, self::categoryFilter($oldTv)));
    }

    #[TestDox('F5: status, dates and category combine, and the paginator counts the right total')]
    public function testFiltersCombine(): void
    {
        self::bootKernel();
        $a = UserFactory::createOne();
        $screen = DeviceCategoryFactory::createOne(['name' => 'Écran']);
        $other = DeviceCategoryFactory::createOne(['name' => 'Tablette']);
        $match = self::requestAt($a, '2027-01-05 10:00:00', PickupStatus::Published);
        self::itemOf($match, $screen);
        $wrongStatus = self::requestAt($a, '2027-01-05 11:00:00', PickupStatus::Cancelled);
        self::itemOf($wrongStatus, $screen);
        $wrongDate = self::requestAt($a, '2027-01-09 10:00:00', PickupStatus::Published);
        self::itemOf($wrongDate, $screen);
        $wrongCategory = self::requestAt($a, '2027-01-05 12:00:00', PickupStatus::Published);
        self::itemOf($wrongCategory, $other);
        $filter = new PickupRequestFilter();
        $filter->status = PickupStatus::Published;
        $filter->createdFrom = new \DateTimeImmutable('2027-01-05', new \DateTimeZone('Europe/Paris'));
        $filter->createdTo = new \DateTimeImmutable('2027-01-06', new \DateTimeZone('Europe/Paris'));
        $filter->category = $screen;

        $paginator = static::getContainer()->get(PaginatorInterface::class);
        $pagination = $paginator->paginate(
            static::getContainer()->get(PickupRequestRepository::class)->createRequesterListQueryBuilder($a, $filter),
            1,
            10,
        );

        self::assertSame(1, $pagination->getTotalItemCount());
    }

    /**
     * @return list<int|null>
     */
    private function list(User $requester, PickupRequestFilter $filter): array
    {
        $qb = static::getContainer()->get(PickupRequestRepository::class)->createRequesterListQueryBuilder($requester, $filter);

        return array_map(
            static fn (PickupRequest $request): ?int => $request->getId(),
            $qb->getQuery()->getResult(),
        );
    }

    private static function categoryFilter(DeviceCategory $category): PickupRequestFilter
    {
        $filter = new PickupRequestFilter();
        $filter->category = $category;

        return $filter;
    }

    private static function requestAt(User $user, string $createdAt, PickupStatus $status): PickupRequest
    {
        return PickupRequestFactory::createOne([
            'requester' => $user,
            'status' => $status,
            'createdAt' => new \DateTimeImmutable($createdAt, new \DateTimeZone('Europe/Paris')),
        ]);
    }

    private static function itemOf(PickupRequest $request, DeviceCategory $category): void
    {
        PickupItemFactory::createOne(['pickupRequest' => $request, 'deviceCategory' => $category]);
    }

    private static function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
