<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\Collector;

use App\Entity\User;
use App\Enum\CollectorStatus;
use App\Enum\PayoutAccountStatus;
use App\Factory\UserFactory;
use App\Payment\InMemoryPaymentGateway;
use App\Payment\PaymentGatewayInterface;
use App\Tests\Functional\CollectorTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * « Compte de paiement » on the collector profile (spec 006). Stripe is the in-memory gateway; the
 * kernel is not rebooted so that its journal covers the whole test.
 */
final class CollectorPayoutAccountTest extends WebTestCase
{
    use CollectorTestTrait;
    use Factories;

    private const string START = '/collector/payout-account';
    private const string DASHBOARD = '/collector/payout-account/dashboard';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
    }

    /**
     * @return iterable<string, array{?string, bool, string, string}>
     */
    public static function stateProvider(): iterable
    {
        yield 'not created' => [null, false, 'À créer', 'Créer mon compte de paiement'];
        yield 'incomplete' => ['acct_test_1', false, 'À compléter', 'Reprendre l’inscription'];
        yield 'ready' => ['acct_test_1', true, 'Prêt', 'Ouvrir mon espace Stripe'];
    }

    #[DataProvider('stateProvider')]
    #[TestDox('F1: the profile shows the state of the payout account and the matching action')]
    public function testTheProfileShowsTheState(?string $accountId, bool $payoutsEnabled, string $label, string $button): void
    {
        $this->login($accountId, $payoutsEnabled);

        $this->client->request('GET', '/collector/profile');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#payout-account', $label);
        self::assertSelectorCount(1, '#payout-account button');
        self::assertSelectorTextContains('#payout-account button', $button);
    }

    #[TestDox('F1: a rejected profile has no payout account section')]
    public function testARejectedProfileHasNoSection(): void
    {
        $this->login(status: CollectorStatus::Rejected);

        $this->client->request('GET', '/collector/profile');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#payout-account');
    }

    #[TestDox('F2: starting creates one account with the email only, stores it and leads to the hosted onboarding')]
    public function testStartingCreatesTheAccount(): void
    {
        $user = $this->login();

        $this->post(self::START);

        $profile = self::reloadProfile($user);
        $accountId = $profile->getPaymentAccountId();
        self::assertNotNull($accountId);
        self::assertResponseRedirects('https://connect.stripe.test/onboarding/'.$accountId, Response::HTTP_SEE_OTHER);
        self::assertSame(PayoutAccountStatus::Incomplete, $profile->getPayoutAccountStatus());
        self::assertSame(CollectorStatus::Pending, $profile->getStatus());
        self::assertSame([$user->getEmail()], array_column(self::gateway()->createdPayoutAccounts(), 'email'));
    }

    #[TestDox('F2: resuming keeps the same account')]
    public function testResumingKeepsTheAccount(): void
    {
        $user = $this->login();
        $this->post(self::START);
        $accountId = self::reloadProfile($user)->getPaymentAccountId();

        $this->post(self::START);

        self::assertResponseRedirects('https://connect.stripe.test/onboarding/'.$accountId, Response::HTTP_SEE_OTHER);
        self::assertSame($accountId, self::reloadProfile($user)->getPaymentAccountId());
        self::assertCount(1, self::gateway()->createdPayoutAccounts());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routeProvider(): iterable
    {
        yield 'start' => ['POST', self::START];
        yield 'dashboard' => ['POST', self::DASHBOARD];
        yield 'return' => ['GET', '/collector/payout-account/return'];
        yield 'refresh' => ['GET', '/collector/payout-account/refresh'];
    }

    #[DataProvider('routeProvider')]
    #[TestDox('F3: a visitor is sent to the login page')]
    public function testAVisitorIsSentToTheLogin(string $method, string $url): void
    {
        $this->client->request($method, $url);

        self::assertResponseRedirects('/login');
        self::assertSame([], self::gateway()->createdPayoutAccounts());
    }

    #[TestDox('F3: an account without profile is sent to the application')]
    public function testAnAccountWithoutProfileIsSentToTheApplication(): void
    {
        $this->login();
        $token = $this->token();
        $this->client->loginUser(UserFactory::createOne());
        $this->client->request('GET', '/collector/payout-account/return');
        self::assertResponseRedirects('/collector/apply');

        $this->client->request('POST', self::START, ['_token' => $token]);

        self::assertStringNotContainsString('stripe', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame([], self::gateway()->createdPayoutAccounts());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function actionProvider(): iterable
    {
        yield 'start' => [self::START];
        yield 'dashboard' => [self::DASHBOARD];
    }

    #[DataProvider('actionProvider')]
    #[TestDox('F3: a rejected profile can neither create nor open an account')]
    public function testARejectedProfileIsRefused(string $url): void
    {
        $user = $this->login();
        $token = $this->token();
        self::reloadProfile($user)->setStatus(CollectorStatus::Rejected);
        self::entityManager()->flush();

        $this->client->request('POST', $url, ['_token' => $token]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame([], self::gateway()->createdPayoutAccounts());
    }

    #[DataProvider('actionProvider')]
    #[TestDox('F3: without a valid CSRF token Stripe is never reached')]
    public function testACsrfTokenIsRequired(string $url): void
    {
        $user = $this->login('acct_test_1', true);

        $this->client->request('POST', $url, ['_token' => 'wrong']);

        self::assertStringNotContainsString('stripe.test', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame('acct_test_1', self::reloadProfile($user)->getPaymentAccountId());
        self::assertSame([], self::gateway()->createdPayoutAccounts());
    }

    #[TestDox('F4: when only the link fails, the created account is kept and resumed later')]
    public function testAFailedLinkKeepsTheAccount(): void
    {
        $user = $this->login();
        self::gateway()->failAccountLinks();

        $this->post(self::START);

        self::assertResponseRedirects('/collector/profile', Response::HTTP_SEE_OTHER);
        $accountId = self::reloadProfile($user)->getPaymentAccountId();
        self::assertNotNull($accountId);

        self::gateway()->failAccountLinks(false);
        $this->post(self::START);

        self::assertResponseRedirects('https://connect.stripe.test/onboarding/'.$accountId);
        self::assertCount(1, self::gateway()->createdPayoutAccounts());
    }

    #[TestDox('F4: when Stripe is unavailable a message says so and nothing is stored')]
    public function testStripeUnavailable(): void
    {
        $user = $this->login();
        self::gateway()->failPayoutAccounts();

        $this->post(self::START);

        self::assertResponseRedirects('/collector/profile', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=alert]', 'Stripe ne répond pas');
        self::assertNull(self::reloadProfile($user)->getPaymentAccountId());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function comeBackProvider(): iterable
    {
        yield 'return' => ['/collector/payout-account/return', 'Stripe vérifie vos informations'];
        yield 'expired link' => ['/collector/payout-account/refresh', 'Le lien vers Stripe a expiré'];
    }

    #[DataProvider('comeBackProvider')]
    #[TestDox('F5: coming back from Stripe shows a message and never changes the state')]
    public function testComingBackChangesNothing(string $url, string $message): void
    {
        $user = $this->login('acct_test_1');

        $this->client->request('GET', $url);

        self::assertResponseRedirects('/collector/profile');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', $message);
        self::assertSame(PayoutAccountStatus::Incomplete, self::reloadProfile($user)->getPayoutAccountStatus());
    }

    #[TestDox('F6: a ready account opens the Stripe space')]
    public function testAReadyAccountOpensTheDashboard(): void
    {
        $this->login('acct_test_1', true);

        $this->post(self::DASHBOARD);

        self::assertResponseRedirects('https://connect.stripe.test/dashboard/acct_test_1', Response::HTTP_SEE_OTHER);
    }

    #[TestDox('F6: an account that is not ready goes back to the profile')]
    public function testAnIncompleteAccountHasNoDashboard(): void
    {
        $this->login('acct_test_1');

        $this->post(self::DASHBOARD);

        self::assertResponseRedirects('/collector/profile', Response::HTTP_SEE_OTHER);
    }

    #[TestDox('F7: the eleventh action within an hour is refused')]
    public function testTheActionsAreRateLimited(): void
    {
        $this->login('acct_test_1');
        $token = $this->token();
        for ($attempt = 1; $attempt <= 10; ++$attempt) {
            $this->client->request('POST', self::START, ['_token' => $token]);
            self::assertResponseRedirects('https://connect.stripe.test/onboarding/acct_test_1');
        }

        $this->client->request('POST', self::START, ['_token' => $token]);

        self::assertResponseRedirects('/collector/profile', Response::HTTP_SEE_OTHER);
    }

    private function login(?string $accountId = null, bool $payoutsEnabled = false, CollectorStatus $status = CollectorStatus::Pending): User
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user, ['status' => $status, 'paymentAccountId' => $accountId, 'payoutsEnabled' => $payoutsEnabled]);
        $this->client->loginUser($user);

        return $user;
    }

    private function token(): string
    {
        return (string) $this->client->request('GET', '/collector/profile')->filter('#payout-account input[name=_token]')->attr('value');
    }

    private function post(string $url): void
    {
        $this->client->request('POST', $url, ['_token' => $this->token()]);
    }

    private static function gateway(): InMemoryPaymentGateway
    {
        $gateway = static::getContainer()->get(PaymentGatewayInterface::class);
        self::assertInstanceOf(InMemoryPaymentGateway::class, $gateway);

        return $gateway;
    }
}
