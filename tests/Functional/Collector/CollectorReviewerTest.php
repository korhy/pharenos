<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collector;

use App\Collector\CollectorReviewer;
use App\Collector\Exception\PayoutAccountNotReady;
use App\Collector\Exception\ReviewNotAllowed;
use App\Entity\AdminActionLog;
use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Factory\UserFactory;
use App\Tests\Functional\CollectorReviewTestTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The decision reads the latest state: the database is changed by DBAL after the entity is read.
 */
final class CollectorReviewerTest extends KernelTestCase
{
    use CollectorReviewTestTrait;
    use Factories;

    /**
     * @return iterable<string, array{array<string, mixed>, class-string<\Throwable>}>
     */
    public static function staleProvider(): iterable
    {
        yield 'status already changed' => [['status' => 'rejected'], ReviewNotAllowed::class];
        yield 'account no longer ready' => [['payouts_enabled' => 0], PayoutAccountNotReady::class];
    }

    /**
     * @param array<string, mixed>     $change
     * @param class-string<\Throwable> $expected
     */
    #[DataProvider('staleProvider')]
    #[TestDox('F13: an approval decided on a stale entity is refused')]
    public function testAStaleEntityIsNotApproved(array $change, string $expected): void
    {
        self::bootKernel();
        $id = self::candidate()->getId();
        [$profile, $admin] = self::staleEntities($id, $change);

        try {
            static::getContainer()->get(CollectorReviewer::class)->approve($profile, $admin);
            self::fail('The approval should be refused.');
        } catch (\Throwable $exception) {
            self::assertInstanceOf($expected, $exception);
        }

        // Read by DBAL: the entity manager is closed after a failed transaction.
        $connection = static::getContainer()->get(Connection::class);
        self::assertSame($change['status'] ?? 'pending', $connection->fetchOne('SELECT status FROM collector_profile WHERE id = ?', [$id]));
        self::assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM admin_action_log'));
        self::assertQueuedEmailCount(0);
    }

    #[TestDox('F13: an account that became ready after the entity was read is approved')]
    public function testAnAccountThatBecameReadyIsApproved(): void
    {
        self::bootKernel();
        $id = self::candidate(false, ['paymentAccountId' => 'acct_test_late'])->getId();
        [$profile, $admin] = self::staleEntities($id, ['payouts_enabled' => 1]);

        static::getContainer()->get(CollectorReviewer::class)->approve($profile, $admin);

        self::assertSame('approved', self::reviewState($id)['status']);
        self::assertSame(1, self::countRows(AdminActionLog::class));
    }

    /**
     * @param array<string, mixed> $change columns written behind the back of the entity manager
     *
     * @return array{CollectorProfile, User}
     */
    private static function staleEntities(?int $profileId, array $change): array
    {
        $adminId = UserFactory::new()->admin()->create()->getId();
        $profile = self::reload(CollectorProfile::class, $profileId);
        $admin = self::entityManager()->find(User::class, $adminId);
        self::assertInstanceOf(CollectorProfile::class, $profile);
        self::assertNotNull($admin);
        // Loads the entity before the change.
        $profile->getStatus();
        static::getContainer()->get(Connection::class)->update('collector_profile', $change, ['id' => $profileId]);

        return [$profile, $admin];
    }
}
