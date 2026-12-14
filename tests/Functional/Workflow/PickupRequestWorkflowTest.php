<?php

declare(strict_types=1);

namespace App\Tests\Functional\Workflow;

use App\Entity\PickupRequest;
use App\Entity\StatusHistory;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\DeviceCategoryFactory;
use App\Factory\PaymentFactory;
use App\Factory\PickupRequestFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The `pickup_request` state machine, its `publish` guard and the history listener (FR-14, CDC §5).
 */
final class PickupRequestWorkflowTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PickupRequestTestTrait;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        self::bootKernel();
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function transitionProvider(): iterable
    {
        yield 'publish' => ['publish', ['draft'], ['published']];
        yield 'accept' => ['accept', ['published'], ['accepted']];
        yield 'withdraw' => ['withdraw', ['accepted'], ['published']];
        yield 'confirm_handover' => ['confirm_handover', ['accepted'], ['collected']];
        yield 'declare_deposit' => ['declare_deposit', ['collected'], ['deposited']];
        yield 'close' => ['close', ['deposited'], ['closed']];
        yield 'cancel' => ['cancel', ['accepted', 'published'], ['cancelled']];
        yield 'expire' => ['expire', ['published'], ['expired']];
    }

    /**
     * @param list<string> $froms
     * @param list<string> $tos
     */
    #[DataProvider('transitionProvider')]
    #[TestDox('F47: the state machine declares each transition of the CDC')]
    public function testTheTransitionIsDeclared(string $name, array $froms, array $tos): void
    {
        $actualFroms = [];
        $actualTos = [];
        foreach ($this->workflow(new PickupRequest(UserFactory::createOne(), self::frozenNow()))->getDefinition()->getTransitions() as $transition) {
            if ($transition->getName() === $name) {
                $actualFroms = [...$actualFroms, ...$transition->getFroms()];
                $actualTos = [...$actualTos, ...$transition->getTos()];
            }
        }
        self::assertSame($froms, self::sorted(array_unique($actualFroms)));
        self::assertSame($tos, self::sorted(array_unique($actualTos)));
    }

    #[TestDox('F47: it is a state machine with 8 places, 8 transitions, draft as initial place, and a new request is a draft')]
    public function testTheDefinition(): void
    {
        $request = new PickupRequest(UserFactory::createOne(), self::frozenNow());
        $workflow = $this->workflow($request);
        $definition = $workflow->getDefinition();

        self::assertSame(PickupStatus::Draft, $request->getStatus());
        self::assertSame(['draft'], array_values($definition->getInitialPlaces()));
        self::assertCount(8, $definition->getPlaces());
        self::assertSame(
            ['accept', 'cancel', 'close', 'confirm_handover', 'declare_deposit', 'expire', 'publish', 'withdraw'],
            self::sorted(array_unique(array_map(static fn ($transition): string => $transition->getName(), $definition->getTransitions()))),
        );
        // A state machine holds a single place: a draft has exactly one marking, and is refused every other source.
        self::assertSame(['draft' => 1], $workflow->getMarking($request)->getPlaces());
        self::assertFalse($workflow->can($request, 'accept'));
    }

    #[TestDox('F48: publish needs a paid payment: refused without payment or with a pending one, no history row')]
    public function testPublishNeedsAPaidPayment(): void
    {
        $withoutPayment = PickupRequestFactory::createOne(['requester' => UserFactory::createOne(), 'status' => PickupStatus::Draft]);
        $pending = PickupRequestFactory::createOne(['requester' => UserFactory::createOne(), 'status' => PickupStatus::Draft]);
        PaymentFactory::createOne(['pickupRequest' => $pending, 'amountCents' => 5500, 'platformFeeCents' => 1100, 'collectorAmountCents' => 4400, 'currency' => 'EUR', 'status' => PaymentStatus::Pending, 'checkoutSessionId' => 'cs_test_p']);
        $ids = [$withoutPayment->getId(), $pending->getId()];

        foreach ($ids as $id) {
            $request = self::reloadRequest($id);
            $workflow = $this->workflow($request);
            self::assertFalse($workflow->can($request, 'publish'));
            try {
                $workflow->apply($request, 'publish');
                self::fail('The transition must be refused.');
            } catch (NotEnabledTransitionException) {
            }
        }
        self::entityManager()->flush();
        self::assertSame(0, self::countRows(StatusHistory::class));
    }

    #[TestDox('F48: publish is allowed with a paid payment on a draft, and not on a published request')]
    public function testPublishIsAllowedWithAPaidPayment(): void
    {
        $draft = PickupRequestFactory::createOne(['requester' => UserFactory::createOne(), 'status' => PickupStatus::Draft]);
        $published = PickupRequestFactory::createOne(['requester' => UserFactory::createOne(), 'status' => PickupStatus::Published, 'reference' => 'PH-ABCD2345']);
        foreach ([$draft, $published] as $index => $request) {
            PaymentFactory::createOne(['pickupRequest' => $request, 'amountCents' => 5500, 'platformFeeCents' => 1100, 'collectorAmountCents' => 4400, 'currency' => 'EUR', 'status' => PaymentStatus::Paid, 'checkoutSessionId' => 'cs_test_'.$index, 'paidAt' => self::frozenNow()]);
        }
        $ids = [$draft->getId(), $published->getId()];

        $draft = self::reloadRequest($ids[0]);
        $published = self::reloadRequest($ids[1]);

        self::assertTrue($this->workflow($draft)->can($draft, 'publish'));
        self::assertFalse($this->workflow($published)->can($published, 'publish'));
    }

    #[TestDox('F49: a transition writes one history row, without author when nobody is signed in')]
    public function testTheHistoryRowHasNoAuthorWithoutToken(): void
    {
        $request = $this->paidDraft();

        $this->workflow($request)->apply($request, 'publish');
        self::entityManager()->flush();

        $history = self::entityManager()->getRepository(StatusHistory::class)->findAll();
        self::assertCount(1, $history);
        self::assertSame([PickupStatus::Draft, PickupStatus::Published, null], [$history[0]->getFromStatus(), $history[0]->getToStatus(), $history[0]->getActor()]);
        self::assertSame('2027-01-04 10:00:00', $history[0]->getCreatedAt()->format('Y-m-d H:i:s'));
    }

    #[TestDox('F49: with a signed-in user, the history row carries that author')]
    public function testTheHistoryRowCarriesTheSignedInUser(): void
    {
        $actor = UserFactory::new()->admin()->create();
        $request = $this->paidDraft();
        static::getContainer()->get(TokenStorageInterface::class)->setToken(new UsernamePasswordToken($actor, 'main', $actor->getRoles()));

        $this->workflow($request)->apply($request, 'publish');
        self::entityManager()->flush();

        $history = self::entityManager()->getRepository(StatusHistory::class)->findAll();
        self::assertCount(1, $history);
        self::assertSame($actor->getId(), $history[0]->getActor()?->getId());
    }

    #[TestDox('F49: each publication gets its own reference, the clock date and a receipt email')]
    public function testEachPublicationGetsAReferenceAndAnEmail(): void
    {
        $first = $this->paidDraft();
        $second = $this->paidDraft();

        $this->workflow($first)->apply($first, 'publish');
        $this->workflow($second)->apply($second, 'publish');
        self::entityManager()->flush();

        foreach ([$first, $second] as $request) {
            self::assertMatchesRegularExpression('/^PH-[0-9A-HJKMNP-TV-Z]{8}$/', (string) $request->getReference());
            self::assertSame('2027-01-04 10:00:00', $request->getPublishedAt()?->format('Y-m-d H:i:s'));
        }
        self::assertNotSame($first->getReference(), $second->getReference());
        self::assertSame(2, self::countRows(StatusHistory::class));
        self::assertQueuedEmailCount(2);
    }

    private function workflow(PickupRequest $request): WorkflowInterface
    {
        return static::getContainer()->get('workflow.registry')->get($request, 'pickup_request');
    }

    private function paidDraft(): PickupRequest
    {
        $laptop = DeviceCategoryFactory::createOne(['priceCents' => 1250]);
        $screen = DeviceCategoryFactory::createOne(['priceCents' => 3000]);
        $request = self::completeDraft(UserFactory::createOne(), $laptop, $screen, true);
        PaymentFactory::createOne(['pickupRequest' => $request, 'amountCents' => 5500, 'platformFeeCents' => 1100, 'collectorAmountCents' => 4400, 'currency' => 'EUR', 'status' => PaymentStatus::Paid, 'checkoutSessionId' => 'cs_test_'.bin2hex(random_bytes(4)), 'paymentIntentId' => 'pi_'.bin2hex(random_bytes(4)), 'paidAt' => self::frozenNow()]);
        $id = $request->getId();

        return self::reloadRequest($id);
    }

    /**
     * @param array<array-key, string> $values
     *
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        $values = array_values($values);
        sort($values);

        return $values;
    }
}
