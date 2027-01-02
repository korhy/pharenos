<?php

declare(strict_types=1);

namespace App\Tests\Functional\PickupRequest;

use App\Enum\PickupStatus;
use App\Factory\UserFactory;
use App\PickupRequest\Exception\CancellationNotAllowed;
use App\PickupRequest\PickupRequestCanceller;
use App\Tests\Functional\RefundTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * The canceller against a request changed under its feet, and the atomicity of a cancellation (spec 008).
 */
final class PickupRequestCancellerTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RefundTestTrait;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        self::bootKernel();
    }

    /**
     * @return iterable<string, array{PickupStatus}>
     */
    public static function tooLateProvider(): iterable
    {
        yield 'collected meanwhile' => [PickupStatus::Collected];
        yield 'cancelled meanwhile' => [PickupStatus::Cancelled];
    }

    #[DataProvider('tooLateProvider')]
    #[TestDox('F8: a request collected or cancelled meanwhile is refused and nothing changes')]
    public function testAStaleRequestNoLongerCancellableIsRefused(PickupStatus $meanwhile): void
    {
        $id = self::paidRequest()->getId();
        self::entityManager()->clear();
        $stale = self::reloadRequest($id);
        self::entityManager()->getConnection()->executeStatement('UPDATE pickup_request SET status = ? WHERE id = ?', [$meanwhile->value, $id]);
        $before = self::snapshot($id);

        try {
            self::canceller()->cancel($stale, self::REASON);
            self::fail('The cancellation should be refused.');
        } catch (CancellationNotAllowed) {
        }

        self::assertSame($before, self::snapshot($id));
        self::assertSame([], self::queuedRefunds());
        self::assertQueuedEmailCount(0);
    }

    #[TestDox('F8: a request accepted meanwhile is cancelled from accepted and its collector is warned')]
    public function testAStaleRequestAcceptedMeanwhileIsCancelled(): void
    {
        $collector = UserFactory::new()->collector()->create();
        $id = self::paidRequest()->getId();
        self::entityManager()->clear();
        $stale = self::reloadRequest($id);
        self::entityManager()->getConnection()->executeStatement("UPDATE pickup_request SET status = 'accepted', collector_id = ? WHERE id = ?", [$collector->getId(), $id]);

        self::canceller()->cancel($stale, self::REASON);

        $stored = self::snapshot($id);
        self::assertIsArray($stored['history']);
        self::assertCount(1, $stored['history']);
        self::assertSame(['accepted', 'cancelled'], [$stored['history'][0]['from_status'], $stored['history'][0]['to_status']]);
        self::assertQueuedEmailCount(1);
        self::assertSame([$collector->getEmail()], self::recipients(self::emails()[0]));
    }

    #[TestDox('F9: an error at the end of the transition leaves the status, reason, history and payment untouched')]
    public function testAFailedCancellationLeavesTheDatabaseUntouched(): void
    {
        $id = self::acceptedRequest(UserFactory::createOne(), UserFactory::new()->collector()->create())->getId();
        self::entityManager()->clear();
        $request = self::reloadRequest($id);
        $before = self::snapshot($id);
        static::getContainer()->get('event_dispatcher')->addListener(
            'workflow.pickup_request.completed.cancel',
            static fn () => throw new \RuntimeException('Simulated failure at the end of the transition.'),
            -1000,
        );

        try {
            self::canceller()->cancel($request, self::REASON);
            self::fail('The listener error should come out.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Simulated failure at the end of the transition.', $exception->getMessage());
        }

        self::assertSame($before, self::snapshot($id));
    }

    private static function canceller(): PickupRequestCanceller
    {
        $canceller = static::getContainer()->get(PickupRequestCanceller::class);
        self::assertInstanceOf(PickupRequestCanceller::class, $canceller);

        return $canceller;
    }
}
