<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\PickupRequest;
use App\Entity\StripeEvent;
use App\Entity\User;
use App\Enum\PaymentStatus;
use App\Enum\RefundState;
use App\Factory\UserFactory;
use App\Message\RefundPayment;
use App\Payment\PaymentGatewayUnavailable;
use App\Tests\Functional\FreshClientTrait;
use App\Tests\Functional\RefundTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * Signed refund events on POST /webhook/stripe (spec 008). ProcessRefundEvent is routed on sync:// in the
 * test env. Scenario: PH-AAAAAAAA, cancelled, its refund of 5 500 c asked for.
 */
final class StripeRefundWebhookTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use FreshClientTrait;
    use RefundTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        $this->client = self::createClientWithFreshIp();
        $this->client->disableReboot();
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function notedIdProvider(): iterable
    {
        yield 'refund id already noted' => [true];
        yield 'refund id not noted yet' => [false];
    }

    #[DataProvider('notedIdProvider')]
    #[TestDox('F20: a succeeded refund marks the payment refunded and emails the requester once')]
    public function testASucceededRefund(bool $noted): void
    {
        $author = UserFactory::createOne();
        $request = self::refundPendingRequest($author);
        if ($noted) {
            self::paymentOf($request->getId())->markRefundSent('re_test_1');
            self::entityManager()->flush();
        }

        $this->receive($request, 'evt_refund_1', 're_test_1', 'succeeded');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $payment = self::paymentOf($request->getId());
        self::assertSame(PaymentStatus::Refunded, $payment->getStatus());
        self::assertSame('re_test_1', $payment->getRefundId());
        self::assertSame('2027-01-04 10:00:00', $payment->getRefundedAt()?->format('Y-m-d H:i:s'));
        self::assertQueuedEmailCount(1);
        $email = self::emails()[0];
        self::assertSame([$author->getEmail()], self::recipients($email));
        $body = self::normalizedText((string) $email->getHtmlBody());
        self::assertStringContainsString('PH-AAAAAAAA', $body);
        self::assertStringContainsString('55,00 €', $body);
        self::assertStringContainsString('/requests/'.$request->getId(), (string) $email->getHtmlBody());
    }

    #[TestDox('F20: the detail then shows the refunded amount and its date')]
    public function testTheDetailShowsTheRefund(): void
    {
        $author = UserFactory::createOne();
        $request = self::refundPendingRequest($author);
        $this->receive($request, 'evt_refund_1', 're_test_1', 'succeeded');

        $crawler = $this->openDetail($author, $request);

        $alerts = self::alerts($crawler);
        self::assertNotEmpty(array_filter($alerts, static fn (string $text): bool => str_contains($text, '55,00 €') && str_contains($text, '04/01/2027')), implode(' | ', $alerts));
        self::assertStringNotContainsString('Remboursement en cours', self::pageText($this->client));
    }

    #[TestDox('F21: the same event twice, then another success of the same refund: one email, same date, each event recorded once')]
    public function testDuplicatesHaveOneEffect(): void
    {
        $request = self::refundPendingRequest();
        $this->receive($request, 'evt_refund_1', 're_test_1', 'succeeded');
        self::mockTime(self::frozenNow()->modify('+1 day'));

        $this->receive($request, 'evt_refund_1', 're_test_1', 'succeeded');
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->receive($request, 'evt_refund_2', 're_test_1', 'succeeded');
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        self::assertQueuedEmailCount(1);
        self::assertSame('2027-01-04 10:00:00', self::paymentOf($request->getId())->getRefundedAt()?->format('Y-m-d H:i:s'));
        self::assertSame(2, self::countRows(StripeEvent::class));
    }

    #[TestDox('F22: an event signed with another secret gives 400, changes nothing and records nothing')]
    public function testAnotherSecretIsRejected(): void
    {
        $request = self::refundPendingRequest();
        $before = self::snapshot($request->getId());
        $payload = self::refundPayload('evt_refund_bad', 're_test_1', self::intentOf($request), 'succeeded');

        self::postWebhook($this->client, $payload, self::signatureHeader($payload, secret: 'whsec_autre'));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame($before, self::snapshot($request->getId()));
        self::assertSame(0, self::countRows(StripeEvent::class));
        self::assertQueuedEmailCount(0);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function failureProvider(): iterable
    {
        yield 'failed' => ['failed'];
        yield 'canceled' => ['canceled'];
    }

    #[DataProvider('failureProvider')]
    #[TestDox('F23: a failed or canceled refund leaves the payment paid, failed, with one alert only')]
    public function testAFailedRefund(string $status): void
    {
        $request = self::refundPendingRequest();

        $this->receive($request, 'evt_refund_1', 're_test_1', $status);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->receive($request, 'evt_refund_2', 're_test_1', $status);

        $payment = self::paymentOf($request->getId());
        self::assertSame(PaymentStatus::Paid, $payment->getStatus());
        self::assertSame(RefundState::Failed, $payment->getRefundState());
        self::assertQueuedEmailCount(1);
        self::assertSame([self::supportEmail()], self::recipients(self::emails()[0]));
    }

    #[DataProvider('failureProvider')]
    #[TestDox('F23: the detail says the refund did not go through, with the reference and the contact link')]
    public function testTheDetailShowsTheFailure(string $status): void
    {
        $author = UserFactory::createOne();
        $request = self::refundPendingRequest($author);
        $this->receive($request, 'evt_refund_1', 're_test_1', $status);

        $crawler = $this->openDetail($author, $request);

        self::assertNotEmpty(array_filter(self::alerts($crawler), static fn (string $text): bool => str_contains($text, 'n’a pas abouti')));
        self::assertStringContainsString('PH-AAAAAAAA', self::pageText($this->client));
        self::assertGreaterThan(0, $crawler->filter(\sprintf('main a[href^="mailto:%s"]', self::supportEmail()))->count());
    }

    #[TestDox('F24: a failure received before the success of the same refund stays failed, with no refund email')]
    public function testAFailureReceivedFirstWins(): void
    {
        $request = self::refundPendingRequest();
        $this->receive($request, 'evt_refund_1', 're_test_1', 'failed');

        $this->receive($request, 'evt_refund_2', 're_test_1', 'succeeded');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(RefundState::Failed, self::paymentOf($request->getId())->getRefundState());
        self::assertQueuedEmailCount(1);
        self::assertSame([self::supportEmail()], self::recipients(self::emails()[0]));
    }

    #[TestDox('F25: a success followed by a failure of the same refund is failed, the refund date erased, the alert sent')]
    public function testASuccessThatFailsLater(): void
    {
        $request = self::refundPendingRequest();
        $this->receive($request, 'evt_refund_1', 're_test_1', 'succeeded');

        $this->receive($request, 'evt_refund_2', 're_test_1', 'failed');

        $payment = self::paymentOf($request->getId());
        self::assertSame(RefundState::Failed, $payment->getRefundState());
        self::assertSame(PaymentStatus::Paid, $payment->getStatus());
        self::assertNull($payment->getRefundedAt());
        self::assertQueuedEmailCount(2);
        self::assertSame([self::supportEmail()], self::recipients(self::emails()[1]));
    }

    #[TestDox('F26: after a failure, another refund that succeeds is recorded; a late failure of the first changes nothing')]
    public function testARefundRedoneByHand(): void
    {
        $author = UserFactory::createOne();
        $request = self::refundPendingRequest($author);
        $this->receive($request, 'evt_refund_1', 're_test_1', 'failed');

        $this->receive($request, 'evt_refund_2', 're_test_2', 'succeeded');
        $this->receive($request, 'evt_refund_3', 're_test_1', 'failed');

        $payment = self::paymentOf($request->getId());
        self::assertSame(PaymentStatus::Refunded, $payment->getStatus());
        self::assertSame(RefundState::Refunded, $payment->getRefundState());
        self::assertSame('re_test_2', $payment->getRefundId());
        self::assertQueuedEmailCount(2);
        self::assertSame([$author->getEmail()], self::recipients(self::emails()[1]));
    }

    #[TestDox('F31: a second refund that fails too is noted and alerted; its late success changes nothing')]
    public function testASecondRefundThatFailsToo(): void
    {
        $request = self::refundPendingRequest();
        $this->receive($request, 'evt_refund_1', 're_test_1', 'failed');
        $this->receive($request, 'evt_refund_2', 're_test_2', 'failed');

        $this->receive($request, 'evt_refund_3', 're_test_2', 'succeeded');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $payment = self::paymentOf($request->getId());
        self::assertSame('re_test_2', $payment->getRefundId());
        self::assertSame(RefundState::Failed, $payment->getRefundState());
        self::assertSame(PaymentStatus::Paid, $payment->getStatus());
        self::assertQueuedEmailCount(2);
        foreach (self::emails() as $email) {
            self::assertSame([self::supportEmail()], self::recipients($email));
        }
    }

    /**
     * @return iterable<string, array{string, int, bool}>
     */
    public static function unexpectedRefundProvider(): iterable
    {
        yield 'partial success' => ['succeeded', 1000, true];
        yield 'partial failure' => ['failed', 1000, true];
        yield 'success on a request not cancelled' => ['succeeded', 5500, false];
        yield 'failure on a request not cancelled' => ['failed', 5500, false];
    }

    #[DataProvider('unexpectedRefundProvider')]
    #[TestDox('F27: a partial refund, or a refund of a request not cancelled, changes nothing and is logged as an error')]
    public function testAnUnexpectedRefund(string $status, int $amountCents, bool $cancelled): void
    {
        $request = $cancelled ? self::refundPendingRequest() : self::paidRequest();
        $before = self::snapshot($request->getId());
        $logs = self::recordLogs();

        $this->receive($request, 'evt_refund_1', 're_test_1', $status, $amountCents);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame($before, self::snapshot($request->getId()));
        self::assertTrue($logs->hasErrorRecords());
        self::assertQueuedEmailCount(0);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unfinishedStatusProvider(): iterable
    {
        yield 'pending' => ['pending'];
        yield 'requires action' => ['requires_action'];
    }

    #[DataProvider('unfinishedStatusProvider')]
    #[TestDox('F28: an unfinished refund has no effect')]
    public function testAnUnfinishedRefund(string $status): void
    {
        $request = self::refundPendingRequest();
        $before = self::snapshot($request->getId());

        $this->receive($request, 'evt_refund_1', 're_test_1', $status);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame($before, self::snapshot($request->getId()));
        self::assertQueuedEmailCount(0);
    }

    #[TestDox('F28: a refund of an unknown payment intent is acknowledged and not recorded')]
    public function testAnUnknownPaymentIntent(): void
    {
        $request = self::refundPendingRequest();
        $before = self::snapshot($request->getId());
        $payload = self::refundPayload('evt_refund_1', 're_test_1', 'pi_test_inconnu', 'succeeded');

        self::postWebhook($this->client, $payload, self::signatureHeader($payload));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame($before, self::snapshot($request->getId()));
        self::assertSame(0, self::countRows(StripeEvent::class));
    }

    #[TestDox('F29: the alert goes to the support address with the reference, amount and Stripe ids, and no personal data')]
    public function testTheAlertEmail(): void
    {
        $request = self::personalRequest();
        $intent = self::intentOf($request);

        $this->receive($request, 'evt_refund_1', 're_test_failed1', 'failed');

        self::assertQueuedEmailCount(1);
        self::assertAlert(self::emails()[0], [$intent, 're_test_failed1']);
    }

    #[TestDox('F29: after an abandon the alert has no refund id')]
    public function testTheAlertEmailAfterAnAbandon(): void
    {
        $request = self::personalRequest();
        $intent = self::intentOf($request);
        static::getContainer()->get('event_dispatcher')->dispatch(new WorkerMessageFailedEvent(
            new Envelope(new RefundPayment((int) self::paymentOf($request->getId())->getId()), [new RedeliveryStamp(7)]),
            'async',
            new PaymentGatewayUnavailable('Stripe is down.'),
        ));

        self::assertQueuedEmailCount(1);
        self::assertAlert(self::emails()[0], [$intent]);
        self::assertDoesNotMatchRegularExpression('/\bre_[A-Za-z0-9]/', self::wholeEmail(self::emails()[0]));
    }

    private static function personalRequest(): PickupRequest
    {
        return self::refundPendingRequest(
            UserFactory::createOne(['firstName' => 'Zéphyrine', 'lastName' => 'Quatrevaux', 'email' => 'zq.requester@example.com']),
            ['contactPhone' => '0699887766', 'cancelReason' => 'Motif confidentiel du demandeur'],
        );
    }

    /**
     * @param list<string> $stripeIds
     */
    private static function assertAlert(\Symfony\Component\Mime\Email $email, array $stripeIds): void
    {
        self::assertSame([self::supportEmail()], self::recipients($email));
        self::assertCount(0, $email->getCc());
        self::assertCount(0, $email->getBcc());
        $content = self::wholeEmail($email);
        foreach (['PH-AAAAAAAA', '55,00 €', ...$stripeIds] as $expected) {
            self::assertStringContainsString($expected, $content);
        }
        foreach (['Zéphyrine', 'Quatrevaux', 'zq.requester@example.com', '0699887766', '5 rue Victor Hugo', 'Lyon', 'Motif confidentiel du demandeur'] as $personal) {
            self::assertStringNotContainsString($personal, $content);
        }
    }

    private static function intentOf(PickupRequest $request): string
    {
        return (string) self::paymentOf($request->getId())->getPaymentIntentId();
    }

    private static function refundPayload(string $eventId, string $refundId, string $paymentIntent, string $status, int $amountCents = 5500): string
    {
        return json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => 'failed' === $status ? 'refund.failed' : 'refund.updated',
            'data' => ['object' => [
                'id' => $refundId,
                'object' => 'refund',
                'payment_intent' => $paymentIntent,
                'status' => $status,
                'amount' => $amountCents,
            ]],
        ], \JSON_THROW_ON_ERROR);
    }

    private function receive(PickupRequest $request, string $eventId, string $refundId, string $status, int $amountCents = 5500): void
    {
        $payload = self::refundPayload($eventId, $refundId, self::intentOf($request), $status, $amountCents);
        self::postWebhook($this->client, $payload, self::signatureHeader($payload));
    }

    private function openDetail(User $author, PickupRequest $request): Crawler
    {
        $this->client->loginUser($author);
        $crawler = $this->client->request('GET', '/requests/'.$request->getId());
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @return list<string>
     */
    private static function alerts(Crawler $crawler): array
    {
        return $crawler->filter('main [data-slot="alert"]')->each(static fn (Crawler $alert): string => self::normalizedText($alert->html()));
    }
}
