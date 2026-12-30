<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\PickupRequest;

use App\Entity\Payment;
use App\Entity\StatusHistory;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\UserFactory;
use App\Tests\Functional\FreshClientTrait;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * The browser comes back from the payment page: read-only, or an abandon (US-2.3, US-3.1, FR-10).
 */
final class PaymentReturnTest extends WebTestCase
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
        $this->client->disableReboot();
    }

    #[TestDox('F34: the return page changes nothing and says the payment is being confirmed, then shows the reference once published')]
    public function testTheReturnPageIsReadOnly(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::launchedDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $url = \sprintf('/requests/%d/payment/return?session_id=cs_test_current', $draft->getId());

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('en cours de confirmation', self::pageText($this->client));
        self::assertSame(PickupStatus::Draft, self::reloadRequest($draft->getId())->getStatus());
        self::assertSame(PaymentStatus::Pending, self::entityManager()->getRepository(Payment::class)->findOneBy([])?->getStatus());
        self::assertSame(0, self::countRows(StatusHistory::class));
        self::assertQueuedEmailCount(0);

        self::postSignedEvent($this->client, 'evt_test_return', 'cs_test_current');
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        $published = self::reloadRequest($draft->getId());
        self::assertNotNull($published->getReference());
        $text = self::pageText($this->client);
        self::assertStringContainsString((string) $published->getReference(), $text);
        self::assertStringNotContainsString('en cours de confirmation', $text);
    }

    #[TestDox('F35: abandoning the payment goes back to the summary, the draft and its pending payment are untouched')]
    public function testAbandoningTheCheckout(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::launchedDraft($user, $laptop, $screen);
        $this->client->loginUser($user);

        $this->client->request('GET', \sprintf('/requests/%d/payment/cancel', $draft->getId()));

        self::assertResponseRedirects(\sprintf('/requests/%d/summary', $draft->getId()), Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertStringContainsString('non finalisé', self::pageText($this->client));
        self::assertSame(PickupStatus::Draft, self::reloadRequest($draft->getId())->getStatus());
        $payment = self::entityManager()->getRepository(Payment::class)->findOneBy([]);
        self::assertSame(PaymentStatus::Pending, $payment?->getStatus());
        self::assertSame('cs_test_current', $payment->getCheckoutSessionId());
        self::assertSame([], self::gateway()->expiredSessionIds());
    }

    #[TestDox('F36: after an abandon the payment can be launched again: new session, old one expired, one payment')]
    public function testResumingAfterAnAbandon(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $token = self::csrfToken($this->client, \sprintf('/requests/%d/summary', $draft->getId()), 'checkout');
        $checkoutUrl = \sprintf('/requests/%d/checkout', $draft->getId());
        self::postForm($this->client, $checkoutUrl, 'checkout', ['dataWipeConfirmed' => '1'], $token);
        $first = (string) self::entityManager()->getRepository(Payment::class)->findOneBy([])?->getCheckoutSessionId();
        $this->client->request('GET', \sprintf('/requests/%d/payment/cancel', $draft->getId()));

        self::postForm($this->client, $checkoutUrl, 'checkout', ['dataWipeConfirmed' => '1'], $token);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertStringStartsWith('https://checkout.stripe.test/pay/', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame([$first], self::gateway()->expiredSessionIds());
        self::assertSame(1, self::countRows(Payment::class));
        self::assertNotSame($first, self::entityManager()->getRepository(Payment::class)->findOneBy([])?->getCheckoutSessionId());
    }

    #[TestDox('F39: the return page of a published request links to its detail, not while the payment is pending')]
    public function testReturnPageLinksToTheDetailOncePublished(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $published = self::publishedRequest($user, $laptop, $screen);
        $pending = self::launchedDraft($user, $laptop, $screen, 'cs_test_pending');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', \sprintf('/requests/%d/payment/return', $published->getId()));
        $link = $crawler->filter('main')->selectLink('Voir ma demande');

        self::assertCount(1, $link);
        self::assertSame(\sprintf('/requests/%d', $published->getId()), $link->attr('href'));

        $crawler = $this->client->request('GET', \sprintf('/requests/%d/payment/return?session_id=cs_test_pending', $pending->getId()));

        self::assertStringContainsString('en cours de confirmation', self::pageText($this->client));
        self::assertCount(0, $crawler->filter('main')->selectLink('Voir ma demande'));
    }
}
