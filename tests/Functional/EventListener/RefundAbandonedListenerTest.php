<?php

declare(strict_types=1);

namespace App\Tests\Functional\EventListener;

use App\Enum\RefundState;
use App\Message\RefundPayment;
use App\Payment\PaymentGatewayUnavailable;
use App\Tests\Functional\RefundTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * A worker failure handed to the real dispatcher: Symfony decides whether the message is retried.
 */
final class RefundAbandonedListenerTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RefundTestTrait;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        self::bootKernel();
    }

    #[TestDox('F17: nothing happens while a retry is still possible')]
    public function testNothingHappensWhileARetryRemains(): void
    {
        $id = self::refundPendingRequest()->getId();
        $before = self::snapshot($id);

        self::workerFails(new RefundPayment((int) self::paymentOf($id)->getId()), 6);

        self::assertSame($before, self::snapshot($id));
        self::assertQueuedEmailCount(0);
    }

    #[TestDox('F17: once the retries are exhausted the refund fails, with one alert')]
    public function testAnExhaustedRefundFails(): void
    {
        $id = self::refundPendingRequest()->getId();

        self::workerFails(new RefundPayment((int) self::paymentOf($id)->getId()), 7);

        self::assertSame(RefundState::Failed, self::paymentOf($id)->getRefundState());
        self::assertQueuedEmailCount(1);
        self::assertSame([self::supportEmail()], self::recipients(self::emails()[0]));
    }

    #[TestDox('F17: the same abandon received again sends no second alert')]
    public function testASecondAbandonSendsNoSecondAlert(): void
    {
        $id = self::refundPendingRequest()->getId();
        $paymentId = (int) self::paymentOf($id)->getId();
        self::workerFails(new RefundPayment($paymentId), 7);

        self::workerFails(new RefundPayment($paymentId), 7);

        self::assertQueuedEmailCount(1);
    }

    #[TestDox('F17: another exhausted message changes no refund')]
    public function testAnotherExhaustedMessageIsNotARefund(): void
    {
        $id = self::refundPendingRequest()->getId();
        $before = self::snapshot($id);

        self::workerFails(new \stdClass(), 7);

        self::assertSame($before, self::snapshot($id));
        self::assertQueuedEmailCount(0);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function knownOutcomeProvider(): iterable
    {
        yield 'already refunded' => ['refunded'];
        yield 'refund id already noted' => ['sent'];
    }

    #[DataProvider('knownOutcomeProvider')]
    #[TestDox('F19: an abandon after a confirmation, or once the id is noted, changes nothing and alerts nobody')]
    public function testAnAbandonAfterStripeAnsweredIsIgnored(string $case): void
    {
        $id = self::refundPendingRequest()->getId();
        $payment = self::paymentOf($id);
        'refunded' === $case ? $payment->markRefunded('re_test_1', self::frozenNow()) : $payment->markRefundSent('re_test_1');
        self::entityManager()->flush();
        $paymentId = (int) $payment->getId();
        $before = self::snapshot($id);

        self::workerFails(new RefundPayment($paymentId), 7);

        self::assertSame($before, self::snapshot($id));
        self::assertQueuedEmailCount(0);
    }

    private static function workerFails(object $message, int $retriesDone): void
    {
        self::entityManager()->clear();
        static::getContainer()->get('event_dispatcher')->dispatch(new WorkerMessageFailedEvent(
            new Envelope($message, [new RedeliveryStamp($retriesDone)]),
            'async',
            new PaymentGatewayUnavailable('Stripe is down.'),
        ));
    }
}
