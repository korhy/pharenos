<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\PickupRequest;

use App\Entity\Payment;
use App\Entity\PickupRequest;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\PaymentFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * Who may open and post what, on the request pages (FR-1, FR-16, US-4).
 */
final class PickupRequestAccessTest extends WebTestCase
{
    use Factories;
    use PickupRequestTestTrait;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function requestUrlProvider(): iterable
    {
        yield 'new request' => ['GET', '/requests/new'];
        yield 'items' => ['GET', '/requests/{id}/items'];
        yield 'location' => ['GET', '/requests/{id}/location'];
        yield 'summary' => ['GET', '/requests/{id}/summary'];
        yield 'payment return' => ['GET', '/requests/{id}/payment/return'];
        yield 'payment cancel' => ['GET', '/requests/{id}/payment/cancel'];
        yield 'post new request' => ['POST', '/requests/new'];
        yield 'post checkout' => ['POST', '/requests/{id}/checkout'];
    }

    #[DataProvider('requestUrlProvider')]
    #[TestDox('F1: an anonymous visitor is redirected to the login, nothing is created')]
    public function testAnonymousIsRedirectedToTheLogin(string $method, string $url): void
    {
        $client = self::createClient();
        $client->disableReboot();
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $draft = self::completeDraft(UserFactory::createOne(), $laptop, $screen);
        $drafts = self::countRows(PickupRequest::class);

        $client->request($method, str_replace('{id}', (string) $draft->getId(), $url), 'POST' === $method ? ['pickup_items' => ['items' => []]] : []);

        self::assertResponseRedirects('/login');
        self::assertSame($drafts, self::countRows(PickupRequest::class));
        self::assertSame(0, self::countRows(Payment::class));
        self::assertSame([], self::gateway()->createdRequests());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function strangerAndUrlProvider(): iterable
    {
        foreach (['other requester', 'collector', 'admin'] as $who) {
            foreach (['/requests/{id}/items', '/requests/{id}/location', '/requests/{id}/summary', '/requests/{id}/payment/return', '/requests/{id}/payment/cancel'] as $url) {
                yield \sprintf('%s on %s', $who, $url) => [$who, $url];
            }
        }
    }

    #[DataProvider('strangerAndUrlProvider')]
    #[TestDox('F2: another requester, a collector or an administrator gets 403')]
    public function testStrangersGetForbidden(string $who, string $url): void
    {
        $client = self::createClient();
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $draft = self::completeDraft(UserFactory::createOne(), $laptop, $screen);
        $stranger = match ($who) {
            'collector' => UserFactory::new()->collector()->create(),
            'admin' => UserFactory::new()->admin()->create(),
            default => UserFactory::createOne(),
        };
        $client->loginUser($stranger);

        $client->request('GET', str_replace('{id}', (string) $draft->getId(), $url));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[TestDox('F3: another requester posting valid data on a draft gets 403, nothing changes')]
    public function testAnotherRequesterCannotPostOnADraft(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $owner = UserFactory::createOne();
        $draft = self::completeDraft($owner, $laptop, $screen);
        $intruder = UserFactory::createOne();
        $own = self::completeDraft($intruder, $laptop, $screen);
        $client->loginUser($intruder);
        // The tokens only depend on the form and the session: read them on the intruder's own pages.
        $itemsToken = self::csrfToken($client, \sprintf('/requests/%d/items', $own->getId()), 'pickup_items');
        $locationToken = self::csrfToken($client, \sprintf('/requests/%d/location', $own->getId()), 'pickup_location');
        $checkoutToken = self::csrfToken($client, \sprintf('/requests/%d/summary', $own->getId()), 'checkout');
        $before = self::draftState($draft->getId());
        $payments = self::countRows(Payment::class);

        self::postForm($client, \sprintf('/requests/%d/items', $draft->getId()), 'pickup_items', ['items' => [self::itemRow(self::idOf($laptop), 'Intrus', 3)]], $itemsToken);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::postForm($client, \sprintf('/requests/%d/location', $draft->getId()), 'pickup_location', self::locationData(), $locationToken);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::postForm($client, \sprintf('/requests/%d/checkout', $draft->getId()), 'checkout', ['dataWipeConfirmed' => '1'], $checkoutToken);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        self::assertSame($before, self::draftState($draft->getId()));
        self::assertSame($payments, self::countRows(Payment::class));
        self::assertSame([], self::gateway()->createdRequests());
    }

    #[TestDox('F4: the owner of a published request gets 403 on the steps, the summary and the payment, but may open the return page')]
    public function testAPublishedRequestIsReadOnlyForItsOwner(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $owner = UserFactory::createOne();
        $other = self::completeDraft($owner, $laptop, $screen);
        $request = self::completeDraft($owner, $laptop, $screen, true, ['status' => PickupStatus::Published, 'reference' => 'PH-ABCD2345', 'publishedAt' => self::frozenNow()]);
        PaymentFactory::createOne(['pickupRequest' => $request, 'amountCents' => 5500, 'platformFeeCents' => 1100, 'collectorAmountCents' => 4400, 'currency' => 'EUR', 'status' => PaymentStatus::Paid, 'checkoutSessionId' => 'cs_test_paid', 'paymentIntentId' => 'pi_test_1', 'paidAt' => self::frozenNow()]);
        $client->loginUser($owner);
        $checkoutToken = self::csrfToken($client, \sprintf('/requests/%d/summary', $other->getId()), 'checkout');

        foreach (['items', 'location', 'summary', 'payment/cancel'] as $page) {
            $client->request('GET', \sprintf('/requests/%d/%s', $request->getId(), $page));
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN, $page);
        }
        self::postForm($client, \sprintf('/requests/%d/checkout', $request->getId()), 'checkout', ['dataWipeConfirmed' => '1'], $checkoutToken);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame([], self::gateway()->createdRequests());
        self::assertSame([], self::gateway()->expiredSessionIds());

        $client->request('GET', \sprintf('/requests/%d/payment/return', $request->getId()));
        self::assertResponseIsSuccessful();
    }

    #[TestDox('F5: an unknown request id gives 404, where the same pages open for an existing draft')]
    public function testAnUnknownRequestGivesNotFound(): void
    {
        $client = self::createClient();
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $client->loginUser($user);

        foreach (['items', 'summary', 'payment/return'] as $page) {
            $client->request('GET', \sprintf('/requests/%d/%s', $draft->getId(), $page));
            self::assertResponseIsSuccessful($page);
            $client->request('GET', \sprintf('/requests/999999/%s', $page));
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, $page);
        }
        $client->request('POST', '/requests/999999/checkout');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    #[TestDox('F6: an unverified requester is asked to verify the email, and no draft is created')]
    public function testAnUnverifiedRequesterCannotCreateADraft(): void
    {
        $client = self::createClient();
        ['laptop' => $laptop] = self::createCategories();
        $client->loginUser(UserFactory::new()->unverified()->create());

        $crawler = $client->request('GET', '/requests/new');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('vérifi', mb_strtolower(self::pageText($client)));
        self::assertSelectorExists('form[method="post"][action="/verify/email/resend"]');
        self::assertCount(0, $crawler->filter('input[name="pickup_items[_token]"]'));

        $client->request('POST', '/requests/new', ['pickup_items' => ['items' => [self::itemRow(self::idOf($laptop))], '_token' => 'any']]);

        self::assertSame(0, self::countRows(PickupRequest::class));
        self::assertFalse($client->getResponse()->isRedirect() && str_ends_with((string) $client->getResponse()->headers->get('Location'), '/location'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function accountProvider(): iterable
    {
        yield 'verified requester' => ['verified'];
        yield 'unverified requester' => ['unverified'];
        yield 'anonymous' => ['anonymous'];
    }

    #[DataProvider('accountProvider')]
    #[TestDox('F7: the « Nouvelle demande » link is in the header of a signed-in user only')]
    public function testTheNewRequestLinkIsForSignedInUsers(string $account): void
    {
        $client = self::createClient();
        if ('verified' === $account) {
            $client->loginUser(UserFactory::createOne());
        } elseif ('unverified' === $account) {
            $client->loginUser(UserFactory::new()->unverified()->create());
        }

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $link = 'header a[href="/requests/new"]';
        if ('anonymous' === $account) {
            self::assertSelectorNotExists($link);
        } else {
            self::assertSelectorTextContains($link, 'Nouvelle demande');
        }
    }
}
