<?php

declare(strict_types=1);

namespace App\Tests\Functional\MessageHandler;

use App\Enum\PaymentStatus;
use App\Enum\RefundState;
use App\Message\RefundPayment;
use App\MessageHandler\RefundPaymentHandler;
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
 * The refund sent to Stripe by the worker. `async` keeps the messages without handling them in the tests:
 * the message is handed to the handler directly.
 */
final class RefundPaymentHandlerTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RefundTestTrait;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        self::bootKernel();
    }

    #[TestDox('F13: the first pass refunds the frozen amount with the key refund-<reference> and keeps the id; the second does nothing')]
    public function testTheRefundIsSentOnce(): void
    {
        $request = self::refundPendingRequest();
        $payment = self::paymentOf($request->getId());
        $paymentId = (int) $payment->getId();
        $intent = (string) $payment->getPaymentIntentId();
        self::entityManager()->getConnection()->executeStatement('UPDATE device_category SET price_cents = 9999');

        self::handle($paymentId);

        $refunds = self::gateway()->createdRefunds();
        self::assertCount(1, $refunds);
        self::assertSame([$intent, 5500, 'refund-PH-AAAAAAAA'], [$refunds[0]->paymentIntentId, $refunds[0]->amountCents, $refunds[0]->idempotencyKey]);
        self::assertEquals(['payment_id' => $paymentId], $refunds[0]->metadata);
        $stored = self::paymentOf($request->getId());
        self::assertNotEmpty($stored->getRefundId());
        self::assertSame(PaymentStatus::Paid, $stored->getStatus());
        self::assertQueuedEmailCount(0);

        self::handle($paymentId);

        self::assertCount(1, self::gateway()->createdRefunds());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nothingToDoProvider(): iterable
    {
        yield 'no refund asked for' => ['not asked'];
        yield 'already refunded by the webhook' => ['refunded'];
    }

    #[DataProvider('nothingToDoProvider')]
    #[TestDox('F14: nothing is sent to Stripe when no refund is asked for or it is already done')]
    public function testNothingIsSent(string $case): void
    {
        if ('refunded' === $case) {
            $id = self::refundPendingRequest()->getId();
            self::paymentOf($id)->markRefunded('re_test_webhook', self::frozenNow());
            self::entityManager()->flush();
        } else {
            $id = self::paidRequest()->getId();
        }
        $paymentId = (int) self::paymentOf($id)->getId();
        $before = self::snapshot($id);

        self::handle($paymentId);

        self::assertSame([], self::gateway()->createdRefunds());
        self::assertSame($before, self::snapshot($id));
    }

    #[TestDox('F15: an unavailable Stripe lets the exception out and changes nothing')]
    public function testAnUnavailableStripeIsRetried(): void
    {
        $id = self::refundPendingRequest()->getId();
        $paymentId = (int) self::paymentOf($id)->getId();
        $before = self::snapshot($id);
        self::gateway()->failRefunds(true);

        try {
            self::handle($paymentId);
            self::fail('The exception must reach Messenger.');
        } catch (PaymentGatewayUnavailable) {
        }

        self::assertSame($before, self::snapshot($id));
        self::assertQueuedEmailCount(0);
    }

    #[TestDox('F15: once Stripe is back, the same message refunds')]
    public function testTheSameMessageRefundsOnceStripeIsBack(): void
    {
        $id = self::refundPendingRequest()->getId();
        $paymentId = (int) self::paymentOf($id)->getId();
        self::gateway()->failRefunds(true);
        try {
            self::handle($paymentId);
        } catch (PaymentGatewayUnavailable) {
        }
        self::gateway()->failRefunds(false);

        self::handle($paymentId);

        self::assertCount(1, self::gateway()->createdRefunds());
        self::assertNotEmpty(self::paymentOf($id)->getRefundId());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function definitiveFailureProvider(): iterable
    {
        yield 'refused by Stripe' => ['refused'];
        yield 'no payment intent' => ['no intent'];
    }

    #[DataProvider('definitiveFailureProvider')]
    #[TestDox('F16: a definitive refusal, or a payment without intent, fails the refund with one alert')]
    public function testADefinitiveFailure(string $case): void
    {
        $id = self::refundPendingRequest()->getId();
        $paymentId = (int) self::paymentOf($id)->getId();
        if ('refused' === $case) {
            self::gateway()->rejectRefunds(true);
        } else {
            self::entityManager()->getConnection()->executeStatement('UPDATE payment SET payment_intent_id = NULL WHERE id = ?', [$paymentId]);
        }

        self::handle($paymentId);

        self::assertSame(RefundState::Failed, self::paymentOf($id)->getRefundState());
        self::assertQueuedEmailCount(1);
        self::assertSame([self::supportEmail()], self::recipients(self::emails()[0]));
    }

    #[TestDox('F18: a message replayed after an abandon uses the same key, erases the failure and is pending again')]
    public function testAReplayedMessageAfterAnAbandon(): void
    {
        $id = self::refundPendingRequest()->getId();
        $paymentId = (int) self::paymentOf($id)->getId();
        static::getContainer()->get('event_dispatcher')->dispatch(new WorkerMessageFailedEvent(
            new Envelope(new RefundPayment($paymentId), [new RedeliveryStamp(7)]),
            'async',
            new PaymentGatewayUnavailable('Stripe is down.'),
        ));
        self::assertSame(RefundState::Failed, self::paymentOf($id)->getRefundState());

        self::handle($paymentId);

        $refunds = self::gateway()->createdRefunds();
        self::assertCount(1, $refunds);
        self::assertSame('refund-PH-AAAAAAAA', $refunds[0]->idempotencyKey);
        $payment = self::paymentOf($id);
        self::assertNull($payment->getRefundFailedAt());
        self::assertSame(RefundState::Pending, $payment->getRefundState());
    }

    private static function handle(int $paymentId): void
    {
        self::entityManager()->clear();
        $handler = static::getContainer()->get(RefundPaymentHandler::class);
        self::assertInstanceOf(RefundPaymentHandler::class, $handler);

        $handler(new RefundPayment($paymentId));
    }
}
