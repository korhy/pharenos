<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\PickupRequest;

use App\Entity\Payment;
use App\Entity\StatusHistory;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\UserFactory;
use App\Payment\InMemoryPaymentGateway;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * The gateway cannot expire the pending session: nothing is saved nor relaunched (CA39).
 * The failure switch lives in the service: the client does not reboot between the requests.
 */
final class PaymentGatewayFailureTest extends WebTestCase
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

    /**
     * @return iterable<string, array{string}>
     */
    public static function stepProvider(): iterable
    {
        yield 'step 1' => ['items'];
        yield 'step 2' => ['location'];
    }

    #[DataProvider('stepProvider')]
    #[TestDox('F55: with the gateway down, a valid step is refused with 422 and nothing changes; once it is back the same submission works')]
    public function testAStepIsRefusedWhenTheSessionCannotBeExpired(string $step): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::launchedDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $url = \sprintf('/requests/%d/%s', $draft->getId(), $step);
        $formName = 'items' === $step ? 'pickup_items' : 'pickup_location';
        $data = 'items' === $step
            ? ['items' => [self::itemRow(self::idOf($screen), 'Écran seul', 3)]]
            : self::locationData(['slots' => [['date' => '2027-01-10', 'startTime' => '09:00', 'endTime' => '12:00']]]);
        $token = self::csrfToken($this->client, $url, $formName);
        $before = self::draftState($draft->getId());
        $gateway = self::failingGateway();

        $gateway->failExpiries();
        self::postForm($this->client, $url, $formName, $data, $token);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('momentanément indisponible', self::pageText($this->client));
        self::assertSame($before, self::draftState($draft->getId()));
        self::assertSame(PickupStatus::Draft, self::reloadRequest($draft->getId())->getStatus());
        $this->assertPaymentKept();
        self::assertSame([], $gateway->expiredSessionIds());
        self::assertSame([], $gateway->createdRequests());

        $gateway->failExpiries(false);
        self::postForm($this->client, $url, $formName, $data, $token);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(['cs_test_current'], $gateway->expiredSessionIds());
        self::assertNull(self::entityManager()->getRepository(Payment::class)->findOneBy([])?->getCheckoutSessionId());
    }

    #[TestDox('F56: with the gateway down, relaunching the payment gives 503 and the price update is rolled back')]
    public function testTheCheckoutIsRefusedWhenTheSessionCannotBeExpired(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::launchedDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $token = self::csrfToken($this->client, \sprintf('/requests/%d/summary', $draft->getId()), 'checkout');
        $category = self::reloadCategory($laptop->getId());
        $category->setPriceCents(1500);
        self::entityManager()->flush();
        $before = self::draftState($draft->getId());
        $gateway = self::failingGateway();

        $gateway->failExpiries();
        self::postForm($this->client, \sprintf('/requests/%d/checkout', $draft->getId()), 'checkout', ['dataWipeConfirmed' => '1'], $token);

        self::assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);
        self::assertStringContainsString('momentanément indisponible', self::pageText($this->client));
        self::assertSame($before, self::draftState($draft->getId()));
        self::assertSame([['Ordinateur portable', 'Portable de bureau', 2, 'working', 1250], ['Écran', 'Écran 24 pouces', 1, 'out_of_order', 3000]], $before['items']);
        self::assertSame(PickupStatus::Draft, self::reloadRequest($draft->getId())->getStatus());
        self::assertSame(1, self::countRows(Payment::class));
        $this->assertPaymentKept();
        self::assertSame([], $gateway->expiredSessionIds());
        self::assertSame([], $gateway->createdRequests());
        self::assertSame(0, self::countRows(StatusHistory::class));
        self::assertQueuedEmailCount(0);
    }

    private function assertPaymentKept(): void
    {
        $payments = self::entityManager()->getRepository(Payment::class)->findAll();
        self::assertCount(1, $payments);
        self::assertSame(PaymentStatus::Pending, $payments[0]->getStatus());
        self::assertSame('cs_test_current', $payments[0]->getCheckoutSessionId());
        self::assertSame([5500, 1100, 4400], [$payments[0]->getAmountCents(), $payments[0]->getPlatformFeeCents(), $payments[0]->getCollectorAmountCents()]);
    }

    private static function failingGateway(): InMemoryPaymentGateway
    {
        $gateway = static::getContainer()->get(InMemoryPaymentGateway::class);
        self::assertInstanceOf(InMemoryPaymentGateway::class, $gateway);

        return $gateway;
    }
}
