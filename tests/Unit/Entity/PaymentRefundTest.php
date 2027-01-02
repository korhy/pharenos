<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Payment;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PaymentStatus;
use App\Enum\RefundState;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class PaymentRefundTest extends TestCase
{
    #[TestDox('U1: a payment with no refund asked for has no refund state')]
    public function testThereIsNoRefundStateBeforeARequest(): void
    {
        self::assertNull(self::paidPayment()->getRefundState());
    }

    #[TestDox('U1: asking for the refund makes it pending and leaves the payment paid')]
    public function testARequestedRefundIsPending(): void
    {
        $payment = self::paidPayment();

        $payment->requestRefund(self::at('2027-01-04 10:00:00'));

        self::assertSame(RefundState::Pending, $payment->getRefundState());
        self::assertSame(PaymentStatus::Paid, $payment->getStatus());
        self::assertEquals(self::at('2027-01-04 10:00:00'), $payment->getRefundRequestedAt());
    }

    #[TestDox('U1: a confirmed refund marks the payment refunded')]
    public function testAConfirmedRefundIsRefunded(): void
    {
        $payment = self::requestedPayment();

        $payment->markRefunded('re_1', self::at('2027-01-05 10:00:00'));

        self::assertSame(RefundState::Refunded, $payment->getRefundState());
        self::assertSame(PaymentStatus::Refunded, $payment->getStatus());
        self::assertSame('re_1', $payment->getRefundId());
        self::assertEquals(self::at('2027-01-05 10:00:00'), $payment->getRefundedAt());
    }

    #[TestDox('U1: a failed refund is failed')]
    public function testAFailedRefundIsFailed(): void
    {
        $payment = self::requestedPayment();

        $payment->markRefundFailed('re_1', self::at('2027-01-05 10:00:00'));

        self::assertSame(RefundState::Failed, $payment->getRefundState());
        self::assertSame(PaymentStatus::Paid, $payment->getStatus());
        self::assertSame('re_1', $payment->getRefundId());
        self::assertEquals(self::at('2027-01-05 10:00:00'), $payment->getRefundFailedAt());
    }

    #[TestDox('U1: a refund cannot be asked for a payment that is not paid')]
    public function testARefundOfAnUnpaidPaymentIsRefused(): void
    {
        $payment = new Payment(self::request());

        $this->expectException(\LogicException::class);

        $payment->requestRefund(self::at('2027-01-04 10:00:00'));
    }

    #[TestDox('U1: asking a second time has no effect, the first date is kept')]
    public function testASecondRequestKeepsTheFirstDate(): void
    {
        $payment = self::requestedPayment();

        $payment->requestRefund(self::at('2027-01-08 10:00:00'));

        self::assertEquals(self::at('2027-01-04 10:00:00'), $payment->getRefundRequestedAt());
    }

    #[TestDox('U1: a failure after a success goes back to paid and erases the refund date')]
    public function testAFailureAfterASuccessGoesBackToPaid(): void
    {
        $payment = self::requestedPayment();
        $payment->markRefunded('re_1', self::at('2027-01-05 10:00:00'));

        $payment->markRefundFailed('re_1', self::at('2027-01-06 10:00:00'));

        self::assertSame(PaymentStatus::Paid, $payment->getStatus());
        self::assertNull($payment->getRefundedAt());
        self::assertSame(RefundState::Failed, $payment->getRefundState());
    }

    #[TestDox('U1: a failure with no refund id keeps the known one')]
    public function testAFailureWithoutAnIdKeepsTheKnownOne(): void
    {
        $payment = self::requestedPayment();
        $payment->markRefundSent('re_1');

        $payment->markRefundFailed(null, self::at('2027-01-06 10:00:00'));

        self::assertSame('re_1', $payment->getRefundId());
    }

    #[TestDox('U1: a refund sent again erases the failure')]
    public function testSendingErasesTheFailure(): void
    {
        $payment = self::requestedPayment();
        $payment->markRefundFailed(null, self::at('2027-01-05 10:00:00'));

        $payment->markRefundSent('re_2');

        self::assertNull($payment->getRefundFailedAt());
        self::assertSame(RefundState::Pending, $payment->getRefundState());
        self::assertSame('re_2', $payment->getRefundId());
    }

    #[TestDox('U1: a confirmation erases the failure')]
    public function testConfirmingErasesTheFailure(): void
    {
        $payment = self::requestedPayment();
        $payment->markRefundFailed('re_1', self::at('2027-01-05 10:00:00'));

        $payment->markRefunded('re_2', self::at('2027-01-06 10:00:00'));

        self::assertNull($payment->getRefundFailedAt());
        self::assertSame(RefundState::Refunded, $payment->getRefundState());
    }

    private static function requestedPayment(): Payment
    {
        $payment = self::paidPayment();
        $payment->requestRefund(self::at('2027-01-04 10:00:00'));

        return $payment;
    }

    private static function paidPayment(): Payment
    {
        return (new Payment(self::request()))
            ->freezeAmounts(5500, 1100, 4400)
            ->markPaid('pi_test_1', self::at('2027-01-03 10:00:00'));
    }

    private static function request(): PickupRequest
    {
        return new PickupRequest(new User(self::at('2026-01-01 00:00:00')), self::at('2027-01-03 09:00:00'));
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time);
    }
}
