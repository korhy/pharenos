<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\StripeEvent;
use App\Entity\User;
use App\Enum\CollectorStatus;
use App\Enum\PayoutAccountStatus;
use App\Factory\UserFactory;
use App\Payment\InMemoryPaymentGateway;
use App\Payment\PaymentGatewayInterface;
use App\Tests\Functional\CollectorTestTrait;
use App\Tests\Functional\FreshClientTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * POST /webhook/stripe/connect: events of the collectors' accounts, signed with their own secret (spec 006).
 * The state comes from the gateway, not from the event: the payloads below carry no state.
 */
final class StripeConnectWebhookControllerTest extends WebTestCase
{
    use CollectorTestTrait;
    use Factories;
    use FreshClientTrait;

    private const string SECRET = 'whsec_test_pharenos_connect';
    private const string PAYMENT_SECRET = 'whsec_test_pharenos';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClientWithFreshIp();
        $this->client->disableReboot();
    }

    #[TestDox('W1: the account becomes ready, then incomplete when Stripe restricts it; the profile status never changes')]
    public function testTheStateFollowsStripe(): void
    {
        $user = self::collectorWithAccount();

        $this->postEvent('evt_1');
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $profile = self::reloadProfile($user);
        self::assertSame(PayoutAccountStatus::Ready, $profile->getPayoutAccountStatus());
        self::assertSame(CollectorStatus::Pending, $profile->getStatus());

        self::gateway()->restrictPayoutAccount('acct_test_1');
        $this->postEvent('evt_2');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(PayoutAccountStatus::Incomplete, self::reloadProfile($user)->getPayoutAccountStatus());
        self::assertSame(2, self::countRows(StripeEvent::class));
    }

    #[TestDox('W2: the same event delivered twice has one effect')]
    public function testAReplayedEventHasNoEffect(): void
    {
        $user = self::collectorWithAccount();
        $this->postEvent('evt_1');
        self::gateway()->restrictPayoutAccount('acct_test_1');

        $this->postEvent('evt_1');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(PayoutAccountStatus::Ready, self::reloadProfile($user)->getPayoutAccountStatus());
        self::assertSame(1, self::countRows(StripeEvent::class));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function badSecretProvider(): iterable
    {
        yield 'no signature' => [null];
        yield 'secret of the payment webhook' => [self::PAYMENT_SECRET];
    }

    #[DataProvider('badSecretProvider')]
    #[TestDox('W3: a missing or foreign signature gives 400 and changes nothing')]
    public function testABadSignatureIsRejected(?string $secret): void
    {
        $user = self::collectorWithAccount();

        $this->postEvent('evt_1', secret: $secret);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame(PayoutAccountStatus::Incomplete, self::reloadProfile($user)->getPayoutAccountStatus());
        self::assertSame(0, self::countRows(StripeEvent::class));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function ignoredEventProvider(): iterable
    {
        yield 'unknown account' => ['account.updated', 'acct_test_unknown'];
        yield 'other event' => ['payout.paid', 'acct_test_1'];
    }

    #[DataProvider('ignoredEventProvider')]
    #[TestDox('W4: an unknown account or another event is acknowledged and not stored')]
    public function testOtherEventsAreIgnored(string $type, string $accountId): void
    {
        $user = self::collectorWithAccount();

        $this->postEvent('evt_1', $type, $accountId);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(PayoutAccountStatus::Incomplete, self::reloadProfile($user)->getPayoutAccountStatus());
        self::assertSame(0, self::countRows(StripeEvent::class));
    }

    private static function collectorWithAccount(): User
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user, ['paymentAccountId' => 'acct_test_1']);

        return $user;
    }

    private function postEvent(string $eventId, string $type = 'account.updated', string $accountId = 'acct_test_1', ?string $secret = self::SECRET): void
    {
        $payload = json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'account' => $accountId,
            'data' => ['object' => ['id' => $accountId, 'object' => 'account']],
        ], \JSON_THROW_ON_ERROR);
        $server = ['CONTENT_TYPE' => 'application/json'];
        if (null !== $secret) {
            $timestamp = time();
            $server['HTTP_STRIPE_SIGNATURE'] = \sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp.'.'.$payload, $secret));
        }

        $this->client->request('POST', '/webhook/stripe/connect', [], [], $server, $payload);
    }

    private static function gateway(): InMemoryPaymentGateway
    {
        $gateway = static::getContainer()->get(PaymentGatewayInterface::class);
        self::assertInstanceOf(InMemoryPaymentGateway::class, $gateway);

        return $gateway;
    }
}
