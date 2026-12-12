<?php

declare(strict_types=1);

namespace App\Tests\Functional\EventListener;

use App\Entity\AdminActionLog;
use App\Entity\DeviceCategory;
use App\Entity\User;
use App\Enum\AdminAction;
use App\Enum\CollectionPointType;
use App\Factory\CollectionPointFactory;
use App\Factory\DeviceCategoryFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\AdminTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\set;

/**
 * The admin action log relies on the UnitOfWork (change sets, onFlush / postFlush): a real database is needed.
 */
final class AdminActionLogListenerTest extends KernelTestCase
{
    use AdminTestTrait;
    use ClockSensitiveTrait;
    use Factories;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    #[TestDox('F40: an admin creating a category then a point produces two created entries with the initial values')]
    public function testCreationsAreLoggedWithTheirInitialValues(): void
    {
        $now = static::mockTime('2026-12-12 10:00:00');
        $admin = UserFactory::new()->admin()->create();
        $this->logIn($admin);

        $category = DeviceCategoryFactory::createOne([
            'name' => 'Ordinateur', 'description' => null, 'priceCents' => 1250, 'isBulky' => true, 'isActive' => true,
        ]);
        $point = CollectionPointFactory::createOne([
            'name' => 'Déchetterie centrale', 'type' => CollectionPointType::from('dechetterie'),
            'street' => '10 rue de la Paix', 'postalCode' => '75002', 'city' => 'Paris',
            'latitude' => '48.8698000', 'longitude' => '2.3317000', 'openingHours' => 'Lun-Ven', 'source' => null,
            'isActive' => true, 'acceptedCategories' => [$category],
        ]);

        $logs = self::adminLogs();
        self::assertCount(2, $logs);
        foreach ($logs as $log) {
            self::assertSame(AdminAction::from('created'), $log->getAction());
            self::assertSame($admin->getId(), $log->getAdmin()->getId());
            self::assertEquals($now->now(), $log->getOccurredAt());
        }
        self::assertSame('DeviceCategory', $logs[0]->getSubjectType());
        self::assertSame($category->getId(), $logs[0]->getSubjectId());
        self::assertSame($this->wrapAll([
            'name' => 'Ordinateur', 'description' => null, 'priceCents' => 1250, 'isBulky' => true, 'isActive' => true,
        ]), $this->sorted($logs[0]->getChanges()));
        self::assertSame('CollectionPoint', $logs[1]->getSubjectType());
        self::assertSame($point->getId(), $logs[1]->getSubjectId());
        self::assertSame($this->wrapAll([
            'name' => 'Déchetterie centrale', 'type' => 'dechetterie', 'street' => '10 rue de la Paix', 'postalCode' => '75002',
            'city' => 'Paris', 'latitude' => '48.8698000', 'longitude' => '2.3317000', 'openingHours' => 'Lun-Ven',
            'source' => null, 'isActive' => true, 'acceptedCategories' => [$category->getId()],
        ]), $this->sorted($logs[1]->getChanges()));
    }

    #[TestDox('F41: updating the price and the active flag logs only those two fields')]
    public function testAnUpdateLogsOnlyTheChangedFields(): void
    {
        $category = DeviceCategoryFactory::createOne(['name' => 'Lave-linge', 'priceCents' => 1250, 'isActive' => true]);
        $this->logIn(UserFactory::new()->admin()->create());

        set($category, 'priceCents', 1500);
        set($category, 'isActive', false);
        self::entityManager()->flush();

        $logs = self::adminLogs();
        self::assertCount(1, $logs);
        self::assertSame(AdminAction::from('updated'), $logs[0]->getAction());
        self::assertSame([
            'priceCents' => ['old' => 1250, 'new' => 1500],
            'isActive' => ['old' => true, 'new' => false],
        ], $this->sorted($logs[0]->getChanges(), expectedOrder: ['priceCents', 'isActive']));
    }

    #[TestDox('F42: changing only the accepted categories logs the sorted id lists')]
    public function testACollectionChangeIsLoggedAsSortedIdLists(): void
    {
        [$c1, $c2, $c3] = [DeviceCategoryFactory::createOne(), DeviceCategoryFactory::createOne(), DeviceCategoryFactory::createOne()];
        $point = CollectionPointFactory::createOne(['acceptedCategories' => [$c3, $c1]]);
        $this->logIn(UserFactory::new()->admin()->create());

        $point->getAcceptedCategories()->removeElement($c3);
        $point->getAcceptedCategories()->add($c2);
        self::entityManager()->flush();

        $logs = self::adminLogs();
        self::assertCount(1, $logs);
        self::assertSame(AdminAction::from('updated'), $logs[0]->getAction());
        $old = [$c1->getId(), $c3->getId()];
        $new = [$c1->getId(), $c2->getId()];
        sort($old);
        sort($new);
        self::assertSame(['acceptedCategories' => ['old' => $old, 'new' => $new]], $logs[0]->getChanges());
    }

    #[TestDox('F43: reassigning the current values and flushing writes no entry')]
    public function testReassigningTheSameValuesWritesNothing(): void
    {
        $category = DeviceCategoryFactory::createOne(['name' => 'Lave-linge', 'priceCents' => 1250]);
        $this->logIn(UserFactory::new()->admin()->create());

        set($category, 'name', 'Lave-linge');
        set($category, 'priceCents', 1250);
        self::entityManager()->flush();

        self::assertSame(0, self::countRows(AdminActionLog::class));
    }

    #[DataProvider('nonAdminTokenProvider')]
    #[TestDox('F44: no entry without a token, or with a non-admin token')]
    public function testNoEntryWithoutAnAdminToken(?string $role): void
    {
        $user = null === $role ? null : ('collector' === $role ? UserFactory::new()->collector()->create() : UserFactory::createOne());
        if ($user instanceof User) {
            $this->logIn($user);
        }

        $category = DeviceCategoryFactory::createOne(['name' => 'Lave-linge', 'priceCents' => 1250]);
        set($category, 'priceCents', 1500);
        self::entityManager()->flush();

        self::assertSame(0, self::countRows(AdminActionLog::class));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function nonAdminTokenProvider(): iterable
    {
        yield 'no token (fixtures, console)' => [null];
        yield 'ROLE_USER' => ['user'];
        yield 'ROLE_COLLECTOR' => ['collector'];
    }

    #[TestDox('F45: a creation writes exactly one entry, and a later flush adds nothing')]
    public function testACreationWritesExactlyOneEntry(): void
    {
        $this->logIn(UserFactory::new()->admin()->create());

        DeviceCategoryFactory::createOne();
        self::assertSame(1, self::countRows(AdminActionLog::class));

        self::entityManager()->flush();
        self::entityManager()->flush();

        self::assertSame(1, self::countRows(AdminActionLog::class));
    }

    #[TestDox('F46: two admins editing the same category in a row are both logged, the last one wins')]
    public function testTwoAdminsAreLoggedUnderTheirOwnAccount(): void
    {
        $category = DeviceCategoryFactory::createOne(['name' => 'Lave-linge', 'priceCents' => 1000]);
        $first = UserFactory::new()->admin()->create();
        $second = UserFactory::new()->admin()->create();

        $this->logIn($first);
        set($category, 'priceCents', 1500);
        self::entityManager()->flush();
        $this->logIn($second);
        set($category, 'name', 'Sèche-linge');
        self::entityManager()->flush();

        $reloaded = self::reload(DeviceCategory::class, $category->getId());
        self::assertInstanceOf(DeviceCategory::class, $reloaded);
        self::assertSame('Sèche-linge', $reloaded->getName());
        self::assertSame(1500, $reloaded->getPriceCents());
        $logs = self::adminLogs();
        self::assertCount(2, $logs);
        self::assertSame([$first->getId(), $second->getId()], [$logs[0]->getAdmin()->getId(), $logs[1]->getAdmin()->getId()]);
        self::assertSame([AdminAction::from('updated'), AdminAction::from('updated')], [$logs[0]->getAction(), $logs[1]->getAction()]);
    }

    private function logIn(User $user): void
    {
        /** @var TokenStorageInterface $tokenStorage */
        $tokenStorage = static::getContainer()->get(TokenStorageInterface::class);
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, array{old: null, new: mixed}>
     */
    private function wrapAll(array $values): array
    {
        $wrapped = [];
        foreach ($values as $field => $value) {
            $wrapped[$field] = ['old' => null, 'new' => $value];
        }
        ksort($wrapped);

        return $wrapped;
    }

    /**
     * @param array<string, mixed> $changes
     * @param list<string>|null    $expectedOrder
     *
     * @return array<string, mixed>
     */
    private function sorted(array $changes, ?array $expectedOrder = null): array
    {
        if (null !== $expectedOrder) {
            $ordered = [];
            foreach ($expectedOrder as $key) {
                if (\array_key_exists($key, $changes)) {
                    $ordered[$key] = $changes[$key];
                }
            }

            return $ordered + $changes;
        }
        ksort($changes);

        return $changes;
    }
}
