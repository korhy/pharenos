<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\Exception\InvalidWebhookSignature;
use App\Payment\StripeWebhookParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class StripeWebhookParserTest extends TestCase
{
    private const string SECRET = 'whsec_test_pharenos';
    private const string PAYLOAD = '{"id":"evt_test_1","object":"event","type":"checkout.session.completed","data":{"object":{"id":"cs_test_abc","object":"checkout.session","payment_status":"paid","payment_intent":"pi_test_1"}}}';

    #[TestDox('U13: a correctly signed checkout.session.completed gives the event data')]
    public function testASignedEventIsParsed(): void
    {
        $event = (new StripeWebhookParser(webhookSecret: self::SECRET))->parse(self::PAYLOAD, self::header(self::PAYLOAD));

        self::assertSame('evt_test_1', $event->eventId);
        self::assertSame('checkout.session.completed', $event->type);
        self::assertSame('cs_test_abc', $event->sessionId);
        self::assertSame('pi_test_1', $event->paymentIntentId);
        self::assertSame('paid', $event->paymentStatus);
    }

    #[DataProvider('invalidSignatureProvider')]
    #[TestDox('U14: a missing, wrong, stale or malformed signature is rejected')]
    public function testAnInvalidSignatureIsRejected(string $payload, string $header): void
    {
        $this->expectException(InvalidWebhookSignature::class);

        (new StripeWebhookParser(webhookSecret: self::SECRET))->parse($payload, $header);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidSignatureProvider(): iterable
    {
        yield 'empty header' => [self::PAYLOAD, ''];
        yield 'other secret' => [self::PAYLOAD, self::header(self::PAYLOAD, secret: 'whsec_autre')];
        yield 'body changed after signing' => [str_replace('cs_test_abc', 'cs_test_xyz', self::PAYLOAD), self::header(self::PAYLOAD)];
        yield 'timestamp too old' => [self::PAYLOAD, self::header(self::PAYLOAD, time() - 600)];
        yield 'no v1 part' => [self::PAYLOAD, 't='.time()];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refundEventProvider(): iterable
    {
        yield 'created' => ['refund.created', 'pending'];
        yield 'updated' => ['refund.updated', 'succeeded'];
        yield 'failed' => ['refund.failed', 'failed'];
    }

    #[DataProvider('refundEventProvider')]
    #[TestDox('008 U5: a refund event gives the refund id, the payment intent, the status and the amount')]
    public function testARefundEventIsParsed(string $type, string $status): void
    {
        $payload = json_encode(['id' => 'evt_test_r', 'object' => 'event', 'type' => $type, 'data' => ['object' => [
            'id' => 're_test_1', 'object' => 'refund', 'payment_intent' => 'pi_test_1', 'status' => $status, 'amount' => 5500,
        ]]], \JSON_THROW_ON_ERROR);

        $event = (new StripeWebhookParser(webhookSecret: self::SECRET))->parse($payload, self::header($payload));

        self::assertObjectHasProperty('refund', $event);
        self::assertNotNull($event->refund);
        self::assertSame(
            ['re_test_1', 'pi_test_1', $status, 5500],
            [$event->refund->refundId, $event->refund->paymentIntentId, $event->refund->status, $event->refund->amountCents],
        );
    }

    #[TestDox('008 U5: a checkout event carries no refund')]
    public function testACheckoutEventCarriesNoRefund(): void
    {
        $event = (new StripeWebhookParser(webhookSecret: self::SECRET))->parse(self::PAYLOAD, self::header(self::PAYLOAD));

        self::assertObjectHasProperty('refund', $event);
        self::assertNull($event->refund);
    }

    private static function header(string $payload, ?int $timestamp = null, string $secret = self::SECRET): string
    {
        $timestamp ??= time();

        return \sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp.'.'.$payload, $secret));
    }
}
