<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\Exception\RefundRejected;
use App\Payment\PaymentGatewayUnavailable;
use App\Payment\RefundRequest;
use App\Payment\StripePaymentGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;

/**
 * What is sent to Stripe to refund a payment, and how its answer is read. The SDK's HTTP client is replaced: no network.
 */
final class StripeRefundTest extends TestCase
{
    /** @var list<array{method: string, url: string, headers: list<string>, params: array<string, mixed>}> */
    private array $requests = [];

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(CurlClient::instance());
    }

    #[TestDox('U3: one POST on /v1/refunds with the intent, the amount, the payment id and the idempotency key; returns the refund id')]
    public function testTheRefundIsCreated(): void
    {
        $this->stripeAnswers(['id' => 're_1', 'object' => 'refund', 'status' => 'pending']);

        $id = self::gateway()->refund(self::refundRequest());

        self::assertSame('re_1', $id);
        self::assertCount(1, $this->requests);
        self::assertSame('post', $this->requests[0]['method']);
        self::assertStringEndsWith('/v1/refunds', $this->requests[0]['url']);
        self::assertContains('Idempotency-Key: refund-PH-AAAAAAAA', $this->requests[0]['headers']);
        self::assertSame('pi_test_1', $this->requests[0]['params']['payment_intent'] ?? null);
        self::assertSame(5500, $this->requests[0]['params']['amount'] ?? null);
        self::assertSame(['payment_id' => '12'], $this->requests[0]['params']['metadata'] ?? null);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function definitiveErrorProvider(): iterable
    {
        yield '400' => [400, 'charge_already_refunded'];
        yield '404' => [404, 'resource_missing'];
    }

    #[DataProvider('definitiveErrorProvider')]
    #[TestDox('U4: a 400 or a 404 is a definitive refusal')]
    public function testADefinitiveErrorIsARejection(int $status, string $code): void
    {
        $this->stripeAnswers(['error' => ['type' => 'invalid_request_error', 'code' => $code, 'message' => 'Refused']], $status);

        $this->expectException(RefundRejected::class);

        self::gateway()->refund(self::refundRequest());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function temporaryErrorProvider(): iterable
    {
        yield 'rate limited' => [429, 'invalid_request_error'];
        yield 'bad key' => [401, 'invalid_request_error'];
        yield 'server error' => [500, 'api_error'];
    }

    #[DataProvider('temporaryErrorProvider')]
    #[TestDox('U4: a 429, a 401 or a 500 is an unavailable gateway, never a refusal')]
    public function testATemporaryErrorIsAnUnavailableGateway(int $status, string $type): void
    {
        $this->stripeAnswers(['error' => ['type' => $type, 'message' => 'Not now']], $status);
        $request = self::refundRequest();

        try {
            self::gateway()->refund($request);
            self::fail('The Stripe error should be translated.');
        } catch (PaymentGatewayUnavailable|RefundRejected $exception) {
            self::assertInstanceOf(PaymentGatewayUnavailable::class, $exception);
        }
    }

    private static function refundRequest(): RefundRequest
    {
        return new RefundRequest(
            paymentIntentId: 'pi_test_1',
            amountCents: 5500,
            idempotencyKey: 'refund-PH-AAAAAAAA',
            metadata: ['payment_id' => '12'],
        );
    }

    private static function gateway(): StripePaymentGateway
    {
        return new StripePaymentGateway('sk_test_not_a_real_key');
    }

    /**
     * @param array<string, mixed> $body
     */
    private function stripeAnswers(array $body, int $status = 200): void
    {
        $client = self::createStub(ClientInterface::class);
        $client->method('request')->willReturnCallback(function (string $method, string $url, array $headers, ?array $params) use ($body, $status): array {
            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => array_values($headers), 'params' => $params ?? []];

            return [json_encode($body, \JSON_THROW_ON_ERROR), $status, []];
        });
        ApiRequestor::setHttpClient($client);
    }
}
