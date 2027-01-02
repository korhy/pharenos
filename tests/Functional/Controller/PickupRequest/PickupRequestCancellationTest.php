<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\PickupRequest;

use App\Entity\PickupRequest;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\UserFactory;
use App\Tests\Functional\FreshClientTrait;
use App\Tests\Functional\RefundTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * GET and POST /requests/{id}/cancel, and what the detail shows of it (spec 008).
 */
final class PickupRequestCancellationTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use FreshClientTrait;
    use RefundTestTrait;

    private const string FORM = 'pickup_cancellation';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        $this->client = self::createClientWithFreshIp();
        $this->client->disableReboot();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function forbiddenProvider(): iterable
    {
        foreach (['visitor', 'other requester', 'collector of the request', 'administrator'] as $who) {
            foreach (['GET', 'POST'] as $method) {
                yield \sprintf('%s, %s', $who, $method) => [$who, $method];
            }
        }
    }

    #[DataProvider('forbiddenProvider')]
    #[TestDox('F1: a visitor is sent to the login, another account gets 403, and nothing changes')]
    public function testOnlyTheAuthorReachesTheCancellation(string $who, string $method): void
    {
        $collector = UserFactory::new()->collector()->create();
        $request = self::acceptedRequest(UserFactory::createOne(), $collector);
        $before = self::snapshot($request->getId());
        if ('visitor' !== $who) {
            $this->client->loginUser(match ($who) {
                'collector of the request' => $collector,
                'administrator' => UserFactory::new()->admin()->create(),
                default => UserFactory::createOne(),
            });
        }

        $this->client->request($method, self::cancelUrl($request), 'POST' === $method ? [self::FORM => ['reason' => self::REASON, '_token' => 'csrf-token']] : []);

        if ('visitor' === $who) {
            self::assertResponseRedirects('/login');
        } else {
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        }
        self::assertSame([], self::queuedRefunds());
        self::assertQueuedEmailCount(0);
        self::assertSame($before, self::snapshot($request->getId()));
    }

    /**
     * @return iterable<string, array{PickupStatus, bool}>
     */
    public static function linkProvider(): iterable
    {
        yield 'published' => [PickupStatus::Published, true];
        yield 'accepted' => [PickupStatus::Accepted, true];
        yield 'collected' => [PickupStatus::Collected, false];
        yield 'deposited' => [PickupStatus::Deposited, false];
        yield 'closed' => [PickupStatus::Closed, false];
        yield 'cancelled' => [PickupStatus::Cancelled, false];
        yield 'expired' => [PickupStatus::Expired, false];
    }

    #[DataProvider('linkProvider')]
    #[TestDox('F2: the detail links to the cancellation for a published or accepted request only')]
    public function testTheDetailLinksToTheCancellation(PickupStatus $status, bool $offered): void
    {
        $author = UserFactory::createOne();
        $request = self::paidRequest($author, ['status' => $status]);
        self::entityManager()->clear();
        $this->client->loginUser($author);

        $crawler = $this->client->request('GET', '/requests/'.$request->getId());

        self::assertResponseIsSuccessful();
        $links = $crawler->filter(\sprintf('main a[href="%s"]', self::cancelUrl($request)));
        self::assertCount($offered ? 1 : 0, $links);
        if ($offered) {
            self::assertSame('Annuler la demande', trim($links->text()));
        }
    }

    #[TestDox('F2: the cancellation page recalls the reference and the amount, and opening it changes nothing')]
    public function testThePageRecallsTheReferenceAndTheAmount(): void
    {
        $author = UserFactory::createOne();
        $request = self::paidRequest($author);
        $before = self::snapshot($request->getId());
        $this->client->loginUser($author);

        $this->client->request('GET', self::cancelUrl($request));

        self::assertResponseIsSuccessful();
        $text = self::pageText($this->client);
        self::assertStringContainsString('PH-AAAAAAAA', $text);
        self::assertStringContainsString('55,00 €', $text);
        self::assertStringContainsString('Confirmer l’annulation', $text);
        self::assertSelectorExists('textarea[name="pickup_cancellation[reason]"]');
        self::assertSame([], self::queuedRefunds());
        self::assertQueuedEmailCount(0);
        self::assertSame($before, self::snapshot($request->getId()));
    }

    /**
     * @return iterable<string, array{PickupStatus}>
     */
    public static function cancellableProvider(): iterable
    {
        yield 'published' => [PickupStatus::Published];
        yield 'accepted' => [PickupStatus::Accepted];
    }

    #[DataProvider('cancellableProvider')]
    #[TestDox('F3: cancelling records the reason, one history row and one queued refund, without calling Stripe')]
    public function testTheAuthorCancels(PickupStatus $from): void
    {
        $author = UserFactory::createOne();
        $request = PickupStatus::Accepted === $from
            ? self::acceptedRequest($author, UserFactory::new()->collector()->create())
            : self::paidRequest($author);
        self::historyRow($request, PickupStatus::Draft, PickupStatus::Published, '2027-01-03 09:00:00');
        $paymentId = self::paymentOf($request->getId())->getId();
        $this->client->loginUser($author);

        $this->cancel($request, self::REASON);

        self::assertResponseRedirects('/requests/'.$request->getId(), Response::HTTP_SEE_OTHER);
        $refunds = self::queuedRefunds();
        self::assertCount(1, $refunds);
        self::assertSame($paymentId, $refunds[0]->paymentId);
        self::assertSame([], self::gateway()->createdRefunds());
        $stored = self::snapshot($request->getId());
        self::assertIsArray($stored['request']);
        self::assertSame(['cancelled', self::REASON, '2027-01-04 10:00:00'], [$stored['request']['status'], $stored['request']['cancel_reason'], $stored['request']['cancelled_at']]);
        self::assertIsArray($stored['history']);
        self::assertCount(2, $stored['history']);
        $row = $stored['history'][1];
        self::assertEquals([$from->value, 'cancelled', $author->getId(), '2027-01-04 10:00:00'], [$row['from_status'], $row['to_status'], $row['actor_id'], $row['created_at']]);
        $payment = self::paymentOf($request->getId());
        self::assertSame(PaymentStatus::Paid, $payment->getStatus());
        self::assertSame('2027-01-04 10:00:00', $payment->getRefundRequestedAt()?->format('Y-m-d H:i:s'));
    }

    #[TestDox('F3: after the cancellation the detail shows a message, the reason and the refund in progress with its amount')]
    public function testTheDetailShowsTheRefundInProgress(): void
    {
        $author = UserFactory::createOne();
        $request = self::paidRequest($author);
        $this->client->loginUser($author);

        $this->cancel($request, self::REASON);
        $crawler = $this->client->followRedirect();

        $flashes = $crawler->filter('[role="status"]')->count();
        $alert = self::alertText($crawler, 'Remboursement en cours');
        self::assertStringContainsString('55,00 €', $alert);
        self::assertStringContainsString(self::REASON, self::pageText($this->client));
        $reloaded = $this->client->request('GET', '/requests/'.$request->getId());
        self::assertGreaterThan($reloaded->filter('[role="status"]')->count(), $flashes, 'A confirmation message must show once.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidReasonProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces only' => ['    '];
        yield '256 characters' => [str_repeat('é', 256)];
    }

    #[DataProvider('invalidReasonProvider')]
    #[TestDox('F4: an empty, blank or too long reason is explained on the field and changes nothing')]
    public function testAnInvalidReasonIsRefused(string $reason): void
    {
        $author = UserFactory::createOne();
        $request = self::paidRequest($author);
        $before = self::snapshot($request->getId());
        $this->client->loginUser($author);

        $this->cancel($request, $reason);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#pickup_cancellation_reason_error');
        self::assertSame([], self::queuedRefunds());
        self::assertQueuedEmailCount(0);
        self::assertSame($before, self::snapshot($request->getId()));
    }

    #[TestDox('F4: a reason of 255 accented characters is accepted')]
    public function testALongestReasonIsAccepted(): void
    {
        $author = UserFactory::createOne();
        $request = self::paidRequest($author);
        $reason = str_repeat('é', 255);
        $this->client->loginUser($author);

        $this->cancel($request, $reason);

        self::assertResponseRedirects('/requests/'.$request->getId(), Response::HTTP_SEE_OTHER);
        self::assertSame($reason, self::reloadRequest($request->getId())->getCancelReason());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function badTokenProvider(): iterable
    {
        yield 'no token' => [[]];
        yield 'wrong token' => [['_token' => 'invalid']];
    }

    /**
     * @param array<string, string> $token
     */
    #[DataProvider('badTokenProvider')]
    #[TestDox('F5: a missing or wrong CSRF token gives 422 and changes nothing')]
    public function testABadCsrfTokenIsRefused(array $token): void
    {
        $author = UserFactory::createOne();
        $request = self::paidRequest($author);
        $before = self::snapshot($request->getId());
        $this->client->loginUser($author);
        $this->client->request('GET', self::cancelUrl($request));

        $this->client->request('POST', self::cancelUrl($request), [self::FORM => ['reason' => self::REASON] + $token]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame([], self::queuedRefunds());
        self::assertQueuedEmailCount(0);
        self::assertSame($before, self::snapshot($request->getId()));
    }

    /**
     * @return iterable<string, array{PickupStatus, string}>
     */
    public static function notCancellableProvider(): iterable
    {
        foreach ([PickupStatus::Draft, PickupStatus::Collected, PickupStatus::Deposited, PickupStatus::Closed, PickupStatus::Cancelled, PickupStatus::Expired] as $status) {
            foreach (['GET', 'POST'] as $method) {
                yield \sprintf('%s, %s', $status->value, $method) => [$status, $method];
            }
        }
    }

    #[DataProvider('notCancellableProvider')]
    #[TestDox('F6: a request that cannot be cancelled leads back to its detail with an error, and nothing changes')]
    public function testARequestThatCannotBeCancelled(PickupStatus $status, string $method): void
    {
        $author = UserFactory::createOne();
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $published = self::publishedRequest($author, $laptop, $screen);
        $request = PickupStatus::Draft === $status
            ? self::completeDraft($author, $laptop, $screen)
            : self::publishedRequest($author, $laptop, $screen, ['status' => $status]);
        $before = self::snapshot($request->getId());
        $this->client->loginUser($author);
        $token = self::csrfToken($this->client, self::cancelUrl($published), self::FORM);

        $this->client->request($method, self::cancelUrl($request), 'POST' === $method ? [self::FORM => ['reason' => self::REASON, '_token' => $token]] : []);

        self::assertResponseRedirects('/requests/'.$request->getId(), Response::HTTP_SEE_OTHER);
        self::assertSame([], self::queuedRefunds());
        self::assertQueuedEmailCount(0);
        self::assertSame($before, self::snapshot($request->getId()));
        $crawler = $this->client->followRedirect();
        // A draft's detail redirects once more, to its current step.
        while ($this->client->getResponse()->isRedirect()) {
            $crawler = $this->client->followRedirect();
        }
        $alerts = $crawler->filter('[role="alert"]')->count();
        $reloaded = $this->client->request('GET', $this->client->getRequest()->getPathInfo());
        self::assertGreaterThan($reloaded->filter('[role="alert"]')->count(), $alerts, 'An error message must show once.');
    }

    #[TestDox('F7: the cancellation sent twice cancels once: one refund, one history row, one email, the first reason kept')]
    public function testADoubleSubmissionCancelsOnce(): void
    {
        $author = UserFactory::createOne();
        $request = self::acceptedRequest($author, UserFactory::new()->collector()->create());
        $this->client->loginUser($author);
        $token = self::csrfToken($this->client, self::cancelUrl($request), self::FORM);

        self::postForm($this->client, self::cancelUrl($request), self::FORM, ['reason' => self::REASON], $token);
        $first = self::queuedRefunds();
        self::postForm($this->client, self::cancelUrl($request), self::FORM, ['reason' => 'Second envoi'], $token);
        $second = self::queuedRefunds();

        self::assertResponseRedirects('/requests/'.$request->getId(), Response::HTTP_SEE_OTHER);
        self::assertCount(1, $first);
        self::assertSame([], $second);
        self::assertQueuedEmailCount(1);
        $stored = self::snapshot($request->getId());
        self::assertIsArray($stored['history']);
        self::assertCount(1, $stored['history']);
        self::assertSame(self::REASON, self::reloadRequest($request->getId())->getCancelReason());
    }

    #[TestDox('F10: a published request without a paid payment is cancelled, logged as an error, and shows no refund')]
    public function testARequestWithoutAPaidPaymentIsCancelled(): void
    {
        $author = UserFactory::createOne();
        $request = self::paidRequest($author);
        self::entityManager()->getConnection()->executeStatement("UPDATE payment SET status = 'pending', paid_at = NULL WHERE pickup_request_id = ?", [$request->getId()]);
        self::entityManager()->clear();
        $logs = self::recordLogs();
        $this->client->loginUser($author);

        $this->cancel($request, self::REASON);

        self::assertResponseRedirects('/requests/'.$request->getId(), Response::HTTP_SEE_OTHER);
        self::assertSame([], self::queuedRefunds());
        self::assertTrue($logs->hasErrorRecords());
        self::assertSame(PickupStatus::Cancelled, self::reloadRequest($request->getId())->getStatus());
        $this->client->followRedirect();
        $text = self::pageText($this->client);
        self::assertStringNotContainsString('Remboursement en cours', $text);
        self::assertStringNotContainsString('n’a pas abouti', $text);
    }

    #[TestDox('F11: the collector of an accepted request is emailed the reference and the city, never the reason')]
    public function testTheCollectorIsWarned(): void
    {
        $author = UserFactory::createOne();
        $collector = UserFactory::new()->collector()->create();
        $request = self::acceptedRequest($author, $collector);
        $this->client->loginUser($author);

        $this->cancel($request, self::REASON);

        self::assertQueuedEmailCount(1);
        $email = self::emails()[0];
        self::assertSame([$collector->getEmail()], self::recipients($email));
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
            self::assertStringContainsString('PH-AAAAAAAA', self::normalizedText($body));
            self::assertStringContainsString('Lyon', self::normalizedText($body));
        }
        self::assertStringNotContainsString(self::REASON, self::wholeEmail($email));
    }

    #[TestDox('F11: cancelling a published request emails no collector')]
    public function testNoCollectorIsWarnedForAPublishedRequest(): void
    {
        $author = UserFactory::createOne();
        $request = self::paidRequest($author);
        $this->client->loginUser($author);

        $this->cancel($request, self::REASON);

        self::assertResponseRedirects('/requests/'.$request->getId(), Response::HTTP_SEE_OTHER);
        self::assertQueuedEmailCount(0);
    }

    #[TestDox('F12: a reason holding HTML is shown as text on the detail')]
    public function testTheReasonIsEscaped(): void
    {
        $author = UserFactory::createOne();
        $request = self::paidRequest($author);
        $this->client->loginUser($author);

        $this->cancel($request, '<script>alert(1)</script><b>x</b>');
        $crawler = $this->client->followRedirect();

        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;&lt;b&gt;x&lt;/b&gt;', (string) $this->client->getResponse()->getContent());
        self::assertCount(0, $crawler->filter('main script, main b'));
    }

    #[TestDox('F12: the line breaks of the reason are kept on the detail')]
    public function testTheReasonKeepsItsLineBreaks(): void
    {
        $author = UserFactory::createOne();
        $request = self::paidRequest($author);
        $this->client->loginUser($author);

        $this->cancel($request, "Première ligne\nSeconde ligne");
        $this->client->followRedirect();

        self::assertMatchesRegularExpression('#Première ligne\s*<br\s*/?>\s*Seconde ligne#u', (string) $this->client->getResponse()->getContent());
    }

    private static function cancelUrl(PickupRequest $request): string
    {
        return \sprintf('/requests/%d/cancel', $request->getId());
    }

    private function cancel(PickupRequest $request, string $reason): void
    {
        self::submitForm($this->client, self::FORM, self::cancelUrl($request), ['reason' => $reason]);
    }

    private static function alertText(Crawler $crawler, string $needle): string
    {
        $texts = $crawler->filter('main [data-slot="alert"]')->each(static fn (Crawler $alert): string => self::normalizedText($alert->html()));
        $matches = array_values(array_filter($texts, static fn (string $text): bool => str_contains($text, $needle)));
        self::assertCount(1, $matches, \sprintf('One alert must say « %s ».', $needle));

        return $matches[0];
    }
}
