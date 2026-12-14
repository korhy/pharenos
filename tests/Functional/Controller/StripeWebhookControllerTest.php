<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Payment;
use App\Entity\PickupRequest;
use App\Entity\StatusHistory;
use App\Entity\StripeEvent;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\PickupRequestFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\FreshClientTrait;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * POST /webhook/stripe: anonymous, no CSRF, signed with the test secret. ProcessStripeEvent is routed
 * on sync:// in the test env, so the effect is visible when the request ends.
 * Scenario: a reference draft whose payment was launched (frozen prices, pending payment on `cs_test_current`).
 */
final class StripeWebhookControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use FreshClientTrait;
    use PickupRequestTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        $this->client = self::createClientWithFreshIp();
    }

    #[TestDox('F37: a signed, paid event publishes the request, marks the payment paid, writes the history and queues the receipt')]
    public function testAPaidEventPublishesTheRequest(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::launchedDraft($user, $laptop, $screen);

        self::postSignedEvent($this->client, 'evt_test_1', 'cs_test_current', paymentIntent: 'pi_test_1');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $request = self::reloadRequest($draft->getId());
        self::assertSame(PickupStatus::Published, $request->getStatus());
        self::assertMatchesRegularExpression('/^PH-[0-9A-HJKMNP-TV-Z]{8}$/', (string) $request->getReference());
        self::assertSame('2027-01-04 10:00:00', $request->getPublishedAt()?->format('Y-m-d H:i:s'));
        $payment = self::entityManager()->getRepository(Payment::class)->findOneBy([]);
        self::assertSame(PaymentStatus::Paid, $payment?->getStatus());
        self::assertSame('2027-01-04 10:00:00', $payment->getPaidAt()?->format('Y-m-d H:i:s'));
        self::assertSame('pi_test_1', $payment->getPaymentIntentId());
        $history = self::entityManager()->getRepository(StatusHistory::class)->findAll();
        self::assertCount(1, $history);
        self::assertSame([PickupStatus::Draft, PickupStatus::Published, null], [$history[0]->getFromStatus(), $history[0]->getToStatus(), $history[0]->getActor()]);
        self::assertSame('2027-01-04 10:00:00', $history[0]->getCreatedAt()->format('Y-m-d H:i:s'));
        $events = self::entityManager()->getRepository(StripeEvent::class)->findAll();
        self::assertCount(1, $events);
        self::assertSame(['evt_test_1', 'checkout.session.completed'], [$events[0]->getId(), $events[0]->getType()]);

        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'to', $user->getEmail());
        self::assertEmailAddressContains($email, 'from', (string) static::getContainer()->getParameter('app.mail_sender'));
        $body = self::queuedEmailText();
        foreach ([(string) $request->getReference(), 'Portable de bureau', 'Écran 24 pouces', '55,00 €', '04/01/2027'] as $expected) {
            self::assertStringContainsString($expected, $body);
        }
    }

    #[TestDox('F38: the same event delivered twice is acknowledged twice and has one effect')]
    public function testTheSameEventTwiceHasOneEffect(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $draft = self::launchedDraft(UserFactory::createOne(), $laptop, $screen);

        self::postSignedEvent($this->client, 'evt_test_dup', 'cs_test_current');
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertQueuedEmailCount(1);
        $first = self::reloadRequest($draft->getId());
        $reference = $first->getReference();
        $publishedAt = $first->getPublishedAt();

        self::postSignedEvent($this->client, 'evt_test_dup', 'cs_test_current');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        // Since Symfony 8.2 the mailer assertions count the emails of the whole test: still the first one only.
        self::assertQueuedEmailCount(1);
        self::assertSame(1, self::countRows(StatusHistory::class));
        self::assertSame(1, self::countRows(StripeEvent::class));
        $second = self::reloadRequest($draft->getId());
        self::assertSame($reference, $second->getReference());
        self::assertEquals($publishedAt, $second->getPublishedAt());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badSignatureProvider(): iterable
    {
        yield 'no signature' => ['none'];
        yield 'other secret' => ['other secret'];
        yield 'body changed after signing' => ['tampered'];
        yield 'timestamp 10 minutes old' => ['stale'];
        yield 'malformed header' => ['malformed'];
    }

    #[DataProvider('badSignatureProvider')]
    #[TestDox('F39: a missing, wrong, tampered, stale or malformed signature gives 400 and changes nothing')]
    public function testABadSignatureIsRejected(string $case): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $draft = self::launchedDraft(UserFactory::createOne(), $laptop, $screen);
        $payload = self::eventPayload('evt_test_bad', 'cs_test_current');
        $header = match ($case) {
            'none' => null,
            'other secret' => self::signatureHeader($payload, secret: 'whsec_autre'),
            'tampered' => self::signatureHeader(str_replace('pi_test_1', 'pi_test_2', $payload)),
            'stale' => self::signatureHeader($payload, time() - 600),
            default => 'garbage',
        };

        self::postWebhook($this->client, $payload, $header);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertUntouched($draft);
    }

    #[TestDox('F40: an event for an invalidated session is acknowledged and has no effect')]
    public function testAnEventForAnInvalidatedSessionIsIgnored(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        // The payment was launched twice: session 1 was replaced by session 2.
        $draft = self::launchedDraft(UserFactory::createOne(), $laptop, $screen, 'cs_test_session_2');

        self::postSignedEvent($this->client, 'evt_test_old', 'cs_test_session_1');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertUntouched($draft, 'cs_test_session_2');
    }

    #[TestDox('F41: an unknown session is acknowledged and has no effect')]
    public function testAnUnknownSessionIsIgnored(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $draft = self::launchedDraft(UserFactory::createOne(), $laptop, $screen);

        self::postSignedEvent($this->client, 'evt_test_unknown', 'cs_test_inconnue');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertUntouched($draft);
    }

    #[TestDox('F41: an already published request is not published again by another event for the same session')]
    public function testAnotherEventForAPublishedRequestIsIgnored(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $draft = self::launchedDraft(UserFactory::createOne(), $laptop, $screen);
        self::postSignedEvent($this->client, 'evt_test_first', 'cs_test_current');
        $first = self::reloadRequest($draft->getId());
        $reference = $first->getReference();

        self::postSignedEvent($this->client, 'evt_test_second', 'cs_test_current');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        // Since Symfony 8.2 the mailer assertions count the emails of the whole test: still the first one only.
        self::assertQueuedEmailCount(1);
        self::assertSame(1, self::countRows(StatusHistory::class));
        $second = self::reloadRequest($draft->getId());
        self::assertSame($reference, $second->getReference());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function ignoredEventProvider(): iterable
    {
        yield 'unpaid session' => ['checkout.session.completed', 'unpaid'];
        yield 'session expired' => ['checkout.session.expired', 'unpaid'];
    }

    #[DataProvider('ignoredEventProvider')]
    #[TestDox('F42: an unpaid completion or another event type is acknowledged and recorded without effect')]
    public function testOtherEventsAreRecordedWithoutEffect(string $type, string $paymentStatus): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $draft = self::launchedDraft(UserFactory::createOne(), $laptop, $screen);

        self::postSignedEvent($this->client, 'evt_test_other', 'cs_test_current', $type, $paymentStatus);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $events = self::entityManager()->getRepository(StripeEvent::class)->findAll();
        self::assertCount(1, $events);
        self::assertSame($type, $events[0]->getType());
        self::assertUntouched($draft, expectedEvents: 1);
    }

    #[TestDox('F43: a confirmation arriving at the cap of 5 open requests still publishes the request')]
    public function testTheCapDoesNotBlockAConfirmation(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        foreach (range(1, 4) as $ignored) {
            PickupRequestFactory::createOne(['requester' => $user, 'status' => PickupStatus::Published]);
        }
        $draft = self::launchedDraft($user, $laptop, $screen);
        PickupRequestFactory::createOne(['requester' => $user, 'status' => PickupStatus::Published]);

        self::postSignedEvent($this->client, 'evt_test_cap', 'cs_test_current');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(PickupStatus::Published, self::reloadRequest($draft->getId())->getStatus());
        self::assertSame(1, self::countRows(StatusHistory::class));
    }

    #[TestDox('F44: a price change after the launch changes neither the amount paid nor the frozen prices')]
    public function testAPriceChangeDoesNotAffectTheLaunchedPayment(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $draft = self::launchedDraft(UserFactory::createOne(), $laptop, $screen);
        $category = self::reloadCategory(self::idOf($laptop));
        $category->setPriceCents(1500);
        self::entityManager()->flush();

        self::postSignedEvent($this->client, 'evt_test_price', 'cs_test_current');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $payment = self::entityManager()->getRepository(Payment::class)->findOneBy([]);
        self::assertSame([5500, 1100, 4400], [$payment?->getAmountCents(), $payment?->getPlatformFeeCents(), $payment?->getCollectorAmountCents()]);
        $prices = self::draftState($draft->getId())['items'];
        self::assertSame([['Ordinateur portable', 'Portable de bureau', 2, 'working', 1250], ['Écran', 'Écran 24 pouces', 1, 'out_of_order', 3000]], $prices);
        self::assertStringContainsString('55,00 €', self::queuedEmailText());
    }

    #[TestDox('F45: the webhook is limited to 120 per minute and per IP, before the signature is checked')]
    public function testTheWebhookIsRateLimited(): void
    {
        for ($attempt = 1; $attempt <= 120; ++$attempt) {
            self::postWebhook($this->client, '{}', null);
            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST, \sprintf('request %d', $attempt));
        }

        self::postWebhook($this->client, '{}', null);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
    }

    /**
     * The draft is still a draft with its pending payment, and nothing was written or sent.
     */
    private static function assertUntouched(PickupRequest $draft, string $sessionId = 'cs_test_current', int $expectedEvents = 0): void
    {
        $request = self::reloadRequest($draft->getId());
        self::assertSame(PickupStatus::Draft, $request->getStatus());
        self::assertNull($request->getReference());
        $payment = self::entityManager()->getRepository(Payment::class)->findOneBy([]);
        self::assertSame(PaymentStatus::Pending, $payment?->getStatus());
        self::assertSame($sessionId, $payment->getCheckoutSessionId());
        self::assertNull($payment->getPaidAt());
        self::assertSame(0, self::countRows(StatusHistory::class));
        self::assertSame($expectedEvents, self::countRows(StripeEvent::class));
        self::assertQueuedEmailCount(0);
    }
}
