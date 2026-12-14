<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\PickupRequest;

use App\Entity\DeviceCategory;
use App\Entity\Payment;
use App\Entity\PickupItem;
use App\Entity\PickupRequest;
use App\Entity\StatusHistory;
use App\Entity\User;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\PickupRequestFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * Launching the payment (US-2, US-3.3, US-4.4, FR-7, FR-8, FR-9). Form `checkout`: dataWipeConfirmed.
 * The in-memory gateway journal only survives within a kernel: the client does not reboot.
 */
final class PickupRequestCheckoutTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PickupRequestTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        $this->client = self::createClient();
        $this->client->disableReboot();
    }

    #[TestDox('F26: without the data-wipe box ticked, the summary is shown again with an error, nothing is frozen or created')]
    public function testTheBoxMustBeTicked(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);

        self::submitForm($this->client, 'checkout', $this->checkoutUrl($draft), [], null, $this->summaryUrl($draft));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#checkout_dataWipeConfirmed_error');
        self::assertSame(0, self::countRows(Payment::class));
        self::assertSame([], self::gateway()->createdRequests());
        foreach (self::draftState($draft->getId())['items'] as $item) {
            self::assertNull($item[4]);
        }
    }

    #[TestDox('F27: the checkout freezes the prices, records a pending payment and redirects to the hosted session')]
    public function testTheCheckoutCreatesThePaymentAndTheSession(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);

        self::submitForm($this->client, 'checkout', $this->checkoutUrl($draft), ['dataWipeConfirmed' => '1'], null, $this->summaryUrl($draft));

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^https://checkout\.stripe\.test/pay/(cs_test_\w+)$#', $location);
        $sessionId = substr($location, \strlen('https://checkout.stripe.test/pay/'));
        $payments = self::entityManager()->getRepository(Payment::class)->findAll();
        self::assertCount(1, $payments);
        self::assertSame(PaymentStatus::Pending, $payments[0]->getStatus());
        self::assertSame([5500, 1100, 4400, 'EUR'], [$payments[0]->getAmountCents(), $payments[0]->getPlatformFeeCents(), $payments[0]->getCollectorAmountCents(), $payments[0]->getCurrency()]);
        self::assertSame($sessionId, $payments[0]->getCheckoutSessionId());
        self::assertNull($payments[0]->getPaymentIntentId());
        self::assertNull($payments[0]->getPaidAt());
        $reloaded = self::reloadRequest($draft->getId());
        self::assertSame(PickupStatus::Draft, $reloaded->getStatus());
        self::assertNull($reloaded->getReference());
        self::assertSame(0, self::countRows(StatusHistory::class));
        $prices = $reloaded->getItems()->map(static fn (PickupItem $item): ?int => $item->getUnitPriceCents())->toArray();
        sort($prices);
        self::assertSame([1250, 3000], $prices);
        self::assertQueuedEmailCount(0);

        $created = self::gateway()->createdRequests();
        self::assertCount(1, $created);
        $lines = [];
        foreach ($created[0]->lines as $line) {
            $lines[$line->label] = [$line->unitAmountCents, $line->quantity];
        }
        self::assertSame(['Portable de bureau' => [1250, 2], 'Écran 24 pouces' => [3000, 1]], $lines);
        self::assertSame((string) $draft->getId(), $created[0]->clientReferenceId);
        self::assertSame((string) $payments[0]->getId(), (string) $created[0]->metadata['payment_id']);
        self::assertSame($user->getEmail(), $created[0]->customerEmail);
        self::assertStringContainsString(\sprintf('/requests/%d/payment/return', $draft->getId()), $created[0]->successUrl);
        self::assertStringEndsWith(\sprintf('/requests/%d/payment/cancel', $draft->getId()), $created[0]->cancelUrl);
    }

    #[TestDox('F28: launching again expires the previous session and updates the same payment with the current prices')]
    public function testLaunchingAgainReplacesTheSession(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $token = self::csrfToken($this->client, $this->summaryUrl($draft), 'checkout');
        self::postForm($this->client, $this->checkoutUrl($draft), 'checkout', ['dataWipeConfirmed' => '1'], $token);
        $first = $this->sessionIdOf($draft);
        $managed = self::reloadCategory(self::idOf($laptop));
        $managed->setPriceCents(1500);
        self::entityManager()->flush();

        self::postForm($this->client, $this->checkoutUrl($draft), 'checkout', ['dataWipeConfirmed' => '1'], $token);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame([$first], self::gateway()->expiredSessionIds());
        self::assertCount(2, self::gateway()->createdRequests());
        $payments = self::entityManager()->getRepository(Payment::class)->findAll();
        self::assertCount(1, $payments);
        self::assertSame(PaymentStatus::Pending, $payments[0]->getStatus());
        self::assertNotSame($first, $payments[0]->getCheckoutSessionId());
        self::assertSame([6000, 1200, 4800], [$payments[0]->getAmountCents(), $payments[0]->getPlatformFeeCents(), $payments[0]->getCollectorAmountCents()]);
        $prices = self::reloadRequest($draft->getId())->getItems()->map(static fn (PickupItem $item): ?int => $item->getUnitPriceCents())->toArray();
        sort($prices);
        self::assertSame([1500, 3000], $prices);
    }

    #[TestDox('F29: a draft without step 2 cannot launch the payment')]
    public function testAnIncompleteDraftCannotPay(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::stepOneDraft($user, $laptop);
        $this->client->loginUser($user);
        $token = $this->tokenFromAnotherDraft($user, $laptop, $screen);

        self::postForm($this->client, $this->checkoutUrl($draft), 'checkout', ['dataWipeConfirmed' => '1'], $token);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('[role="alert"]');
        self::assertSame(0, self::countRows(Payment::class));
        self::assertSame([], self::gateway()->createdRequests());
    }

    #[TestDox('F30: a deactivated category refuses the payment, with the message naming the device, and keeps an existing session')]
    public function testADeactivatedCategoryCannotPay(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $token = self::csrfToken($this->client, $this->summaryUrl($draft), 'checkout');
        $managed = self::reloadCategory(self::idOf($screen));
        $managed->setIsActive(false);
        self::entityManager()->flush();

        self::postForm($this->client, $this->checkoutUrl($draft), 'checkout', ['dataWipeConfirmed' => '1'], $token);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('[role="alert"]', 'Écran 24 pouces');
        self::assertSame(0, self::countRows(Payment::class));
        self::assertSame([], self::gateway()->createdRequests());
        foreach (self::draftState($draft->getId())['items'] as $item) {
            self::assertNull($item[4]);
        }
    }

    #[TestDox('F30: with a pending payment, a deactivated category does not replace its session')]
    public function testADeactivatedCategoryKeepsThePendingSession(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::launchedDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $token = self::csrfToken($this->client, $this->summaryUrl($draft), 'checkout');
        $managed = self::reloadCategory(self::idOf($screen));
        $managed->setIsActive(false);
        self::entityManager()->flush();

        self::postForm($this->client, $this->checkoutUrl($draft), 'checkout', ['dataWipeConfirmed' => '1'], $token);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame([], self::gateway()->createdRequests());
        self::assertSame([], self::gateway()->expiredSessionIds());
        $payments = self::entityManager()->getRepository(Payment::class)->findAll();
        self::assertCount(1, $payments);
        self::assertSame('cs_test_current', $payments[0]->getCheckoutSessionId());
    }

    /**
     * @return iterable<string, array{list<string>, bool}>
     */
    public static function openRequestsProvider(): iterable
    {
        yield 'five published' => [['published', 'published', 'published', 'published', 'published'], false];
        yield 'mixed open statuses' => [['published', 'published', 'accepted', 'collected', 'deposited'], false];
        yield 'four open, the rest does not count' => [['published', 'accepted', 'collected', 'deposited', 'draft', 'draft', 'draft', 'closed', 'cancelled', 'expired'], true];
    }

    /**
     * @param list<string> $statuses
     */
    #[DataProvider('openRequestsProvider')]
    #[TestDox('F31: from 5 open requests the payment is refused with the cap message, at 4 it is accepted')]
    public function testTheCapOfOpenRequests(array $statuses, bool $accepted): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        foreach ($statuses as $status) {
            PickupRequestFactory::createOne(['requester' => $user, 'status' => PickupStatus::from($status)]);
        }
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);

        self::submitForm($this->client, 'checkout', $this->checkoutUrl($draft), ['dataWipeConfirmed' => '1'], null, $this->summaryUrl($draft));

        if ($accepted) {
            self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
            self::assertStringStartsWith('https://checkout.stripe.test/pay/', (string) $this->client->getResponse()->headers->get('Location'));

            return;
        }
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('[role="alert"]', '5 demandes');
        self::assertSame([], self::gateway()->createdRequests());
    }

    #[TestDox('F31: with 5 open requests, composing a new draft is still possible')]
    public function testComposingADraftIsStillPossibleAtTheCap(): void
    {
        ['laptop' => $laptop] = self::createCategories();
        $user = UserFactory::createOne();
        foreach (range(1, 5) as $ignored) {
            PickupRequestFactory::createOne(['requester' => $user, 'status' => PickupStatus::Published]);
        }
        $this->client->loginUser($user);

        self::submitForm($this->client, 'pickup_items', '/requests/new', ['items' => [self::itemRow(self::idOf($laptop))]]);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(6, self::countRows(PickupRequest::class));
    }

    #[TestDox('F32: an invalid CSRF token on the checkout is refused, nothing is created')]
    public function testAnInvalidCsrfTokenIsRefused(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);

        self::submitForm($this->client, 'checkout', $this->checkoutUrl($draft), ['dataWipeConfirmed' => '1'], 'invalid', $this->summaryUrl($draft));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(0, self::countRows(Payment::class));
        self::assertSame([], self::gateway()->createdRequests());
    }

    #[TestDox('F33: the checkout is limited to 10 per hour and per user')]
    public function testTheCheckoutIsRateLimited(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $token = self::csrfToken($this->client, $this->summaryUrl($draft), 'checkout');

        for ($attempt = 1; $attempt <= 10; ++$attempt) {
            self::postForm($this->client, $this->checkoutUrl($draft), 'checkout', ['dataWipeConfirmed' => '1'], $token);
            self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER, \sprintf('attempt %d', $attempt));
        }
        self::postForm($this->client, $this->checkoutUrl($draft), 'checkout', ['dataWipeConfirmed' => '1'], $token);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertCount(10, self::gateway()->createdRequests());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function editedStepProvider(): iterable
    {
        yield 'step 1' => ['items'];
        yield 'step 2' => ['location'];
    }

    #[DataProvider('editedStepProvider')]
    #[TestDox('F52: saving a step invalidates the pending payment: session expired and cleared, a late payment publishes nothing, the next launch creates a new session')]
    public function testSavingAStepInvalidatesThePendingPayment(string $step): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::launchedDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $checkoutToken = self::csrfToken($this->client, $this->summaryUrl($draft), 'checkout');

        if ('items' === $step) {
            self::submitForm($this->client, 'pickup_items', \sprintf('/requests/%d/items', $draft->getId()), ['items' => [self::itemRow(self::idOf($screen), 'Écran seul', 2)]]);
        } else {
            self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData());
        }

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(['cs_test_current'], self::gateway()->expiredSessionIds());
        $payment = self::entityManager()->getRepository(Payment::class)->findOneBy([]);
        self::assertNotNull($payment);
        self::assertNull($payment->getCheckoutSessionId());

        self::postSignedEvent($this->client, 'evt_test_late', 'cs_test_current');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(PickupStatus::Draft, self::reloadRequest($draft->getId())->getStatus());
        self::assertSame(0, self::countRows(StatusHistory::class));
        self::assertQueuedEmailCount(0);

        self::postForm($this->client, $this->checkoutUrl($draft), 'checkout', ['dataWipeConfirmed' => '1'], $checkoutToken);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertCount(1, self::gateway()->createdRequests());
        self::assertSame(1, self::countRows(Payment::class));
        $payment = self::entityManager()->getRepository(Payment::class)->findOneBy([]);
        self::assertNotNull($payment);
        self::assertNotNull($payment->getCheckoutSessionId());
        self::assertNotSame('cs_test_current', $payment->getCheckoutSessionId());
    }

    private function summaryUrl(PickupRequest $draft): string
    {
        return \sprintf('/requests/%d/summary', $draft->getId());
    }

    private function checkoutUrl(PickupRequest $draft): string
    {
        return \sprintf('/requests/%d/checkout', $draft->getId());
    }

    private function sessionIdOf(PickupRequest $draft): string
    {
        $payment = self::entityManager()->getRepository(Payment::class)->findOneBy([]);
        self::assertNotNull($payment);

        return (string) $payment->getCheckoutSessionId();
    }

    /**
     * The checkout token depends on the session only: read it on the summary of a complete draft.
     */
    private function tokenFromAnotherDraft(User $user, DeviceCategory $laptop, DeviceCategory $screen): string
    {
        $other = self::completeDraft($user, $laptop, $screen);

        return self::csrfToken($this->client, $this->summaryUrl($other), 'checkout');
    }
}
