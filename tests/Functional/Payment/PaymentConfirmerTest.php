<?php

declare(strict_types=1);

namespace App\Tests\Functional\Payment;

use App\Entity\Payment;
use App\Entity\StatusHistory;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\UserFactory;
use App\Payment\PaymentConfirmer;
use App\Repository\PaymentRepository;
use App\Tests\Functional\PickupRequestTestTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\TestDox;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * A confirmation for a session replaced between the payment lookup and the request lock (CA38).
 */
final class PaymentConfirmerTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PickupRequestTestTrait;

    #[TestDox('F53: a session replaced between the lookup and the lock publishes nothing and is logged as an error')]
    public function testASessionReplacedBeforeTheLockIsIgnored(): void
    {
        self::mockTime(self::frozenNow());
        self::bootKernel();
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $draft = self::launchedDraft(UserFactory::createOne(), $laptop, $screen);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $logger = new BufferingLogger();
        $payments = new class(static::getContainer()->get(ManagerRegistry::class), $entityManager->getConnection()) extends PaymentRepository {
            public int $lookups = 0;
            public ?Payment $found = null;

            public function __construct(ManagerRegistry $registry, private readonly Connection $connection)
            {
                parent::__construct($registry);
            }

            public function findOneByCheckoutSessionId(string $sessionId): ?Payment
            {
                ++$this->lookups;
                $this->found = parent::findOneByCheckoutSessionId($sessionId);
                // A step saved or a checkout relaunched, committed between the event and the lock.
                $this->connection->executeStatement(
                    "UPDATE payment SET checkout_session_id = 'cs_test_replaced' WHERE id = :id",
                    ['id' => $this->found?->getId()],
                );

                return $this->found;
            }
        };
        $workflow = static::getContainer()->get('state_machine.pickup_request');
        self::assertInstanceOf(WorkflowInterface::class, $workflow);
        $clock = static::getContainer()->get(ClockInterface::class);
        self::assertInstanceOf(ClockInterface::class, $clock);
        $confirmer = new PaymentConfirmer($payments, $workflow, $entityManager, $clock, $logger);

        $confirmer->confirmCheckoutSession('cs_test_current', 'pi_test_1');

        self::assertSame(1, $payments->lookups);
        self::assertNotNull($payments->found, 'The lookup must find the payment: the re-check branch is the one under test.');
        $request = self::reloadRequest($draft->getId());
        self::assertSame(PickupStatus::Draft, $request->getStatus());
        self::assertNull($request->getReference());
        self::assertNull($request->getPublishedAt());
        $payment = $entityManager->getRepository(Payment::class)->findOneBy([]);
        self::assertNotNull($payment);
        self::assertSame(PaymentStatus::Pending, $payment->getStatus());
        self::assertSame('cs_test_replaced', $payment->getCheckoutSessionId());
        self::assertNull($payment->getPaidAt());
        self::assertNull($payment->getPaymentIntentId());
        self::assertSame(0, self::countRows(StatusHistory::class));
        self::assertQueuedEmailCount(0);
        $errors = array_filter($logger->cleanLogs(), static fn (array $log): bool => 'error' === $log[0]);
        self::assertCount(1, $errors);
        self::assertSame('cs_test_current', array_values($errors)[0][2]['session'] ?? null);
    }
}
