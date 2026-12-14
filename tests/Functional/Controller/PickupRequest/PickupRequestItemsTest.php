<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\PickupRequest;

use App\Entity\Payment;
use App\Entity\PickupItem;
use App\Entity\PickupRequest;
use App\Entity\StatusHistory;
use App\Enum\ItemCondition;
use App\Enum\PickupStatus;
use App\Factory\DeviceCategoryFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * Step 1 of a new request: the devices (US-1, FR-2, FR-5).
 * Form `pickup_items`: a collection `items` of rows {category, label, quantity, condition}.
 */
final class PickupRequestItemsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PickupRequestTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        $this->client = self::createClient();
    }

    #[TestDox('F8: step 1 shows one row with quantity 1 and the active categories sorted by name')]
    public function testTheFormShowsOneRowAndTheActiveCategories(): void
    {
        self::createCategories();
        DeviceCategoryFactory::createOne(['name' => 'Minitel', 'priceCents' => 300, 'isActive' => false]);
        $this->client->loginUser(UserFactory::createOne());

        $crawler = $this->client->request('GET', '/requests/new');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('select[name$="[category]"]'));
        self::assertSame('1', $crawler->filter('input[name="pickup_items[items][0][quantity]"]')->attr('value'));
        $labels = $crawler->filter('select[name="pickup_items[items][0][category]"] option')->each(
            static fn (Crawler $option): array => [(string) $option->attr('value'), trim($option->text())],
        );
        $labels = array_values(array_filter($labels, static fn (array $option): bool => '' !== $option[0]));
        self::assertCount(2, $labels);
        self::assertStringStartsWith('Écran', $labels[0][1]);
        self::assertStringStartsWith('Ordinateur portable', $labels[1][1]);
    }

    #[TestDox('F9: a valid step 1 creates the draft and its items and goes to step 2')]
    public function testAValidStepOneCreatesTheDraft(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        self::submitForm($this->client, 'pickup_items', '/requests/new', ['items' => [
            self::itemRow(self::idOf($laptop), 'Portable de bureau', 2),
            self::itemRow(self::idOf($screen), 'Écran 24 pouces', 1, 'out_of_order'),
        ]]);

        $requests = self::entityManager()->getRepository(PickupRequest::class)->findAll();
        self::assertCount(1, $requests);
        self::assertResponseRedirects(\sprintf('/requests/%d/location', $requests[0]->getId()), Response::HTTP_SEE_OTHER);
        self::assertSame(PickupStatus::Draft, $requests[0]->getStatus());
        self::assertSame($user->getId(), $requests[0]->getRequester()->getId());
        self::assertSame('2027-01-04 10:00:00', $requests[0]->getCreatedAt()->format('Y-m-d H:i:s'));
        self::assertNull($requests[0]->getReference());
        self::assertNull($requests[0]->getPublishedAt());
        self::assertNull($requests[0]->getStreet());
        $items = $requests[0]->getItems()->toArray();
        self::assertCount(2, $items);
        usort($items, static fn (PickupItem $a, PickupItem $b): int => $a->getQuantity() <=> $b->getQuantity());
        self::assertSame(['Écran 24 pouces', 1, ItemCondition::OutOfOrder, null], [$items[0]->getLabel(), $items[0]->getQuantity(), $items[0]->getCondition(), $items[0]->getUnitPriceCents()]);
        self::assertSame(['Portable de bureau', 2, ItemCondition::Working, null], [$items[1]->getLabel(), $items[1]->getQuantity(), $items[1]->getCondition(), $items[1]->getUnitPriceCents()]);
        self::assertSame(0, self::countRows(StatusHistory::class));
        self::assertSame(0, self::countRows(Payment::class));
    }

    /**
     * Each case: the rows (category: laptop | inactive | unknown | none), the selector of the error.
     *
     * @return iterable<string, array{list<array<string, mixed>>, string}>
     */
    public static function invalidItemsProvider(): iterable
    {
        $row = static fn (array $overrides = []): array => $overrides + ['category' => 'laptop', 'label' => 'Portable', 'quantity' => '1', 'condition' => 'working'];

        yield 'no device' => [[], '#pickup_items_items_error'];
        yield 'eleven devices' => [array_fill(0, 11, $row()), '#pickup_items_items_error'];
        yield 'no category' => [[$row(['category' => 'none'])], '#pickup_items_items_0_category_error'];
        yield 'inactive category' => [[$row(['category' => 'inactive'])], '#pickup_items_items_0_category_error'];
        yield 'unknown category' => [[$row(['category' => 'unknown'])], '#pickup_items_items_0_category_error'];
        yield 'empty label' => [[$row(['label' => ''])], '#pickup_items_items_0_label_error'];
        yield 'label of 151 characters' => [[$row(['label' => str_repeat('a', 151)])], '#pickup_items_items_0_label_error'];
        yield 'quantity 0' => [[$row(['quantity' => '0'])], '#pickup_items_items_0_quantity_error'];
        yield 'quantity -1' => [[$row(['quantity' => '-1'])], '#pickup_items_items_0_quantity_error'];
        yield 'quantity 21' => [[$row(['quantity' => '21'])], '#pickup_items_items_0_quantity_error'];
        yield 'quantity 1.5' => [[$row(['quantity' => '1.5'])], '#pickup_items_items_0_quantity_error'];
        yield 'no condition' => [[$row(['condition' => 'none'])], '#pickup_items_items_0_condition_error'];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    #[DataProvider('invalidItemsProvider')]
    #[TestDox('F10: an invalid step 1 gives 422 with the error on the field, nothing is saved')]
    public function testAnInvalidStepOneIsRefused(array $rows, string $errorSelector): void
    {
        ['laptop' => $laptop] = self::createCategories();
        $inactive = DeviceCategoryFactory::createOne(['name' => 'Minitel', 'priceCents' => 300, 'isActive' => false]);
        $this->client->loginUser(UserFactory::createOne());

        self::submitForm($this->client, 'pickup_items', '/requests/new', ['items' => $this->resolveRows($rows, self::idOf($laptop), self::idOf($inactive))]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists($errorSelector);
        self::assertSame(0, self::countRows(PickupRequest::class));
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function boundaryItemsProvider(): iterable
    {
        $row = static fn (array $overrides = []): array => $overrides + ['category' => 'laptop', 'label' => 'Portable', 'quantity' => '1', 'condition' => 'working'];

        yield 'ten devices' => [array_fill(0, 10, $row())];
        yield 'label of 150 characters' => [[$row(['label' => str_repeat('a', 150)])]];
        yield 'quantity 20' => [[$row(['quantity' => '20'])]];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    #[DataProvider('boundaryItemsProvider')]
    #[TestDox('F11: the bounds (10 devices, 150 characters, quantity 20) are accepted')]
    public function testTheBoundsAreAccepted(array $rows): void
    {
        ['laptop' => $laptop] = self::createCategories();
        $this->client->loginUser(UserFactory::createOne());

        self::submitForm($this->client, 'pickup_items', '/requests/new', ['items' => $this->resolveRows($rows, self::idOf($laptop), 0)]);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(1, self::countRows(PickupRequest::class));
    }

    #[TestDox('F12: editing step 1 replaces the items and keeps the address and slots; a refused edit changes nothing')]
    public function testEditingStepOneReplacesTheItems(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $url = \sprintf('/requests/%d/items', $draft->getId());
        $location = self::draftState($draft->getId());

        self::submitForm($this->client, 'pickup_items', $url, ['items' => [self::itemRow(self::idOf($screen), 'Écran seul', 3)]]);

        self::assertResponseRedirects(\sprintf('/requests/%d/location', $draft->getId()), Response::HTTP_SEE_OTHER);
        $after = self::draftState($draft->getId());
        self::assertSame([['Écran', 'Écran seul', 3, 'working', null]], $after['items']);
        self::assertSame($location['street'], $after['street']);
        self::assertSame($location['latitude'], $after['latitude']);
        self::assertSame($location['slots'], $after['slots']);

        self::submitForm($this->client, 'pickup_items', $url, ['items' => [self::itemRow(self::idOf($screen), 'Autre', 21)]]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame($after, self::draftState($draft->getId()));
    }

    #[TestDox('F13: an invalid CSRF token on step 1 is refused, nothing is created or changed')]
    public function testAnInvalidCsrfTokenIsRefused(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $before = self::draftState($draft->getId());

        self::submitForm($this->client, 'pickup_items', '/requests/new', ['items' => [self::itemRow(self::idOf($laptop))]], 'invalid');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(1, self::countRows(PickupRequest::class));

        self::submitForm($this->client, 'pickup_items', \sprintf('/requests/%d/items', $draft->getId()), ['items' => [self::itemRow(self::idOf($screen), 'Intrus', 5)]], 'invalid');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame($before, self::draftState($draft->getId()));
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function resolveRows(array $rows, int $laptopId, int $inactiveId): array
    {
        return array_map(static function (array $row) use ($laptopId, $inactiveId): array {
            $category = $row['category'];
            unset($row['category']);
            $id = match ($category) {
                'laptop' => $laptopId,
                'inactive' => $inactiveId,
                'unknown' => 999999,
                default => null,
            };
            if (null !== $id) {
                $row['category'] = (string) $id;
            }
            if ('none' === ($row['condition'] ?? null)) {
                unset($row['condition']);
            }

            return $row;
        }, $rows);
    }
}
