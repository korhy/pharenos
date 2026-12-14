<?php

declare(strict_types=1);

namespace App\Tests\Functional\MessageHandler;

use App\Dto\ItemData;
use App\Dto\ItemsData;
use App\Entity\DeviceCategory;
use App\Entity\Payment;
use App\Entity\StatusHistory;
use App\Enum\ItemCondition;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\UserFactory;
use App\Message\ProcessStripeEvent;
use App\Payment\CheckoutStarter;
use App\PickupRequest\PickupRequestDraftEditor;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * A message replayed after an error must not have a second effect (edge case « reprise »).
 */
final class ProcessStripeEventHandlerTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PickupRequestTestTrait;

    #[TestDox('F46: the same ProcessStripeEvent handled twice pays once, writes one history row and queues one email')]
    public function testAReplayedMessageHasOneEffect(): void
    {
        $clock = self::mockTime(self::frozenNow());
        self::bootKernel();
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $draft = self::launchedDraft(UserFactory::createOne(), $laptop, $screen);
        $bus = static::getContainer()->get(MessageBusInterface::class);
        $message = new ProcessStripeEvent(
            eventId: 'evt_test_replay',
            type: 'checkout.session.completed',
            sessionId: 'cs_test_current',
            paymentIntentId: 'pi_test_1',
            paymentStatus: 'paid',
        );

        $bus->dispatch($message);
        $paidAt = self::entityManager()->getRepository(Payment::class)->findOneBy([])?->getPaidAt();
        $clock->sleep(3600);
        $bus->dispatch($message);

        $payment = self::entityManager()->getRepository(Payment::class)->findOneBy([]);
        self::assertSame(PaymentStatus::Paid, $payment?->getStatus());
        self::assertEquals($paidAt, $payment->getPaidAt());
        self::assertSame('2027-01-04 10:00:00', $payment->getPaidAt()?->format('Y-m-d H:i:s'));
        self::assertSame(PickupStatus::Published, self::reloadRequest($draft->getId())->getStatus());
        self::assertSame(1, self::countRows(StatusHistory::class));
        self::assertQueuedEmailCount(1);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function replacementProvider(): iterable
    {
        yield 'a step saved' => ['step'];
        yield 'a new checkout' => ['checkout'];
    }

    #[DataProvider('replacementProvider')]
    #[TestDox('F54: an event for a session that was current when received but replaced before it is handled publishes nothing')]
    public function testAnEventForAReplacedSessionIsIgnored(string $cause): void
    {
        self::mockTime(self::frozenNow());
        self::bootKernel();
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $container = static::getContainer();
        $starter = $container->get(CheckoutStarter::class);
        $first = $starter->start(self::reloadRequest($draft->getId()), $user);

        if ('step' === $cause) {
            $items = new ItemsData();
            $row = new ItemData();
            $request = self::reloadRequest($draft->getId());
            $row->category = self::entityManager()->find(DeviceCategory::class, $screen->getId());
            $row->label = 'Écran seul';
            $row->quantity = 3;
            $row->condition = ItemCondition::Working;
            $items->items = [$row];
            $container->get(PickupRequestDraftEditor::class)->updateItems($request, $items);
            $expectedSession = null;
        } else {
            $expectedSession = $starter->start(self::reloadRequest($draft->getId()), $user)->id;
        }
        $bus = $container->get(MessageBusInterface::class);

        $bus->dispatch(new ProcessStripeEvent('evt_test_late', 'checkout.session.completed', $first->id, 'pi_test_1', 'paid'));

        $request = self::reloadRequest($draft->getId());
        self::assertSame(PickupStatus::Draft, $request->getStatus());
        self::assertNull($request->getReference());
        $payment = self::entityManager()->getRepository(Payment::class)->findOneBy([]);
        self::assertNotNull($payment);
        self::assertSame(PaymentStatus::Pending, $payment->getStatus());
        self::assertNull($payment->getPaidAt());
        self::assertNull($payment->getPaymentIntentId());
        self::assertSame($expectedSession, $payment->getCheckoutSessionId());
        self::assertSame(0, self::countRows(StatusHistory::class));
        self::assertQueuedEmailCount(0);

        if (null !== $expectedSession) {
            $bus->dispatch(new ProcessStripeEvent('evt_test_current', 'checkout.session.completed', $expectedSession, 'pi_test_2', 'paid'));

            self::assertSame(PickupStatus::Published, self::reloadRequest($draft->getId())->getStatus());
            self::assertSame(1, self::countRows(StatusHistory::class));
            self::assertQueuedEmailCount(1);
        }
    }
}
