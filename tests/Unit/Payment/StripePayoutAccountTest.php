<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\PaymentGatewayUnavailable;
use App\Payment\StripePaymentGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;

/**
 * What is sent to Stripe for a connected account, and how its answer is read. The SDK's HTTP client is replaced: no network.
 */
final class StripePayoutAccountTest extends TestCase
{
    /** @var list<array{method: string, url: string, headers: list<string>, params: array<string, mixed>}> */
    private array $requests = [];

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(CurlClient::instance());
    }

    #[TestDox('U2: the account is created for transfers only, with the email and nothing else about the person')]
    public function testTheAccountIsCreated(): void
    {
        $this->stripeAnswers(['id' => 'acct_1', 'object' => 'v2.core.account']);

        self::assertSame('acct_1', self::gateway()->createPayoutAccount('camille@example.com', 'payout-account-1'));

        self::assertCount(1, $this->requests);
        self::assertSame('post', $this->requests[0]['method']);
        self::assertStringEndsWith('/v2/core/accounts', $this->requests[0]['url']);
        self::assertContains('Idempotency-Key: payout-account-1', $this->requests[0]['headers']);
        self::assertSame([
            'contact_email' => 'camille@example.com',
            'dashboard' => 'express',
            'identity' => ['country' => 'fr'],
            'defaults' => ['responsibilities' => ['fees_collector' => 'application', 'losses_collector' => 'application']],
            'configuration' => ['recipient' => ['capabilities' => ['stripe_balance' => ['stripe_transfers' => ['requested' => true]]]]],
        ], $this->requests[0]['params']);
    }

    #[TestDox('U2: the hosted onboarding link carries the return and refresh URLs')]
    public function testTheOnboardingLink(): void
    {
        $this->stripeAnswers(['object' => 'v2.core.account_link', 'url' => 'https://connect.stripe.com/setup/1']);

        $url = self::gateway()->createOnboardingLink('acct_1', 'https://app.test/return', 'https://app.test/refresh');

        self::assertSame('https://connect.stripe.com/setup/1', $url);
        self::assertStringEndsWith('/v2/core/account_links', $this->requests[0]['url']);
        self::assertSame([
            'account' => 'acct_1',
            'use_case' => ['type' => 'account_onboarding', 'account_onboarding' => [
                'collection_options' => ['fields' => 'eventually_due'],
                'refresh_url' => 'https://app.test/refresh',
                'return_url' => 'https://app.test/return',
            ]],
        ], $this->requests[0]['params']);
    }

    #[TestDox('U2: the dashboard link opens the collector\'s Stripe space')]
    public function testTheDashboardLink(): void
    {
        $this->stripeAnswers(['object' => 'v2.core.account_link', 'url' => 'https://connect.stripe.com/express_dashboard/1']);

        self::assertSame('https://connect.stripe.com/express_dashboard/1', self::gateway()->createDashboardLink('acct_1', 'https://app.test/profile'));
        self::assertSame([
            'account' => 'acct_1',
            'use_case' => ['type' => 'account_dashboard', 'account_dashboard' => ['refresh_url' => 'https://app.test/profile']],
        ], $this->requests[0]['params']);
    }

    /**
     * @return iterable<string, array{string, string, bool, bool}>
     */
    public static function readinessProvider(): iterable
    {
        yield 'transfers and payouts active' => ['active', 'active', false, true];
        yield 'transfers pending' => ['pending', 'active', false, false];
        yield 'payouts restricted' => ['active', 'restricted', false, false];
        yield 'closed account' => ['active', 'active', true, false];
    }

    #[DataProvider('readinessProvider')]
    #[TestDox('U3: an account is ready when transfers and payouts are active and it is open')]
    public function testReadiness(string $transfers, string $payouts, bool $closed, bool $expected): void
    {
        $this->stripeAnswers(['id' => 'acct_1', 'object' => 'v2.core.account', 'closed' => $closed, 'configuration' => ['recipient' => ['applied' => true, 'capabilities' => ['stripe_balance' => [
            'stripe_transfers' => ['status' => $transfers, 'status_details' => []],
            'payouts' => ['status' => $payouts, 'status_details' => []],
        ]]]]]);

        self::assertSame($expected, self::gateway()->isPayoutAccountReady('acct_1'));
        self::assertStringContainsString('/v2/core/accounts/acct_1', $this->requests[0]['url']);
    }

    #[TestDox('U3: an account without the expected capabilities is not ready')]
    public function testMissingCapabilitiesMeanNotReady(): void
    {
        $this->stripeAnswers(['id' => 'acct_1', 'object' => 'v2.core.account', 'configuration' => null]);

        self::assertFalse(self::gateway()->isPayoutAccountReady('acct_1'));
    }

    #[TestDox('U2: a Stripe error becomes a domain exception and its reason is logged')]
    public function testAStripeErrorIsTranslatedAndLogged(): void
    {
        $this->stripeAnswers(['error' => ['code' => 'invalid', 'message' => 'Refused']], 400);
        $logger = new class extends AbstractLogger {
            /** @var list<array<mixed>> */
            public array $contexts = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->contexts[] = $context;
            }
        };

        try {
            (new StripePaymentGateway('sk_test_not_a_real_key', $logger))->createPayoutAccount('camille@example.com', 'payout-account-1');
            self::fail('The Stripe error should be translated.');
        } catch (PaymentGatewayUnavailable) {
        }

        self::assertCount(1, $logger->contexts);
        self::assertSame(['Refused', 'invalid', 400], [$logger->contexts[0]['stripe_error'], $logger->contexts[0]['stripe_code'], $logger->contexts[0]['http_status']]);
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
