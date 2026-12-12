<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\Admin;

use App\Entity\AdminActionLog;
use App\Entity\CollectionPoint;
use App\Entity\DeviceCategory;
use App\Enum\AdminAction;
use App\Factory\CollectionPointFactory;
use App\Factory\DeviceCategoryFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\AdminTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * Device categories and their price, in the administration (US-1).
 */
final class DeviceCategoryControllerTest extends WebTestCase
{
    use AdminTestTrait;
    use Factories;

    private KernelBrowser $client;
    private int $adminId;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $admin = UserFactory::new()->admin()->create();
        $this->adminId = (int) $admin->getId();
        $this->client->loginUser($admin);
    }

    #[TestDox('F7: the list is paginated by 10, sorted by name, and shows price and flags')]
    public function testTheListIsPaginatedAndSortedByName(): void
    {
        foreach ([7, 3, 11, 1, 9, 5, 2, 10, 4, 8, 6] as $number) {
            DeviceCategoryFactory::createOne(['name' => \sprintf('Catégorie %02d', $number)]);
        }
        DeviceCategoryFactory::createOne(['name' => 'Zèbre', 'priceCents' => 1250, 'isBulky' => true, 'isActive' => false]);

        $first = $this->client->request('GET', '/admin/categories');
        $names = array_map(static fn (string $row): string => (string) preg_replace('/^(Catégorie \d\d|Zèbre).*$/u', '$1', $row), self::rowTexts($first));
        self::assertSame(
            array_map(static fn (int $n): string => \sprintf('Catégorie %02d', $n), range(1, 10)),
            $names,
        );

        $second = $this->client->request('GET', '/admin/categories?page=2');
        $rows = self::rowTexts($second);
        self::assertCount(2, $rows);
        self::assertStringStartsWith('Catégorie 11', $rows[0]);
        self::assertStringStartsWith('Zèbre', $rows[1]);
        self::assertStringContainsString('12,50 €', $rows[1]);
        self::assertMatchesRegularExpression('/oui.*non/u', $rows[1]);
    }

    #[TestDox('F8: the search is case-insensitive')]
    public function testTheSearchIsCaseInsensitive(): void
    {
        DeviceCategoryFactory::createOne(['name' => 'Ordinateur portable']);
        DeviceCategoryFactory::createOne(['name' => 'Écran d\'ORDINATEUR']);
        DeviceCategoryFactory::createOne(['name' => 'Lave-linge']);

        $crawler = $this->client->request('GET', '/admin/categories?q=ordi');

        $rows = self::rowTexts($crawler);
        self::assertCount(2, $rows);
        self::assertStringContainsString('Ordinateur portable', implode('|', $rows));
        self::assertStringContainsString('Écran d\'ORDINATEUR', implode('|', $rows));
        self::assertStringNotContainsString('Lave-linge', implode('|', $rows));
    }

    #[TestDox('F9: the pagination keeps the search')]
    public function testThePaginationKeepsTheSearch(): void
    {
        for ($number = 1; $number <= 12; ++$number) {
            DeviceCategoryFactory::createOne(['name' => \sprintf('Ordinateur %02d', $number)]);
        }
        foreach (['Lave-linge', 'Four', 'Radio'] as $name) {
            DeviceCategoryFactory::createOne(['name' => $name]);
        }

        $first = $this->client->request('GET', '/admin/categories?q=ordi');
        $link = $first->filter('a[href*="page=2"]');
        self::assertGreaterThan(0, $link->count());
        self::assertStringContainsString('q=ordi', (string) $link->first()->attr('href'));

        $second = $this->client->request('GET', '/admin/categories?q=ordi&page=2');
        $rows = self::rowTexts($second);
        self::assertCount(2, $rows);
        foreach ($rows as $row) {
            self::assertStringContainsString('Ordinateur', $row);
        }
    }

    #[TestDox('F10: a valid form creates the category, trimmed, priced in cents, then redirects with a success message')]
    public function testAValidFormCreatesTheCategory(): void
    {
        self::submitForm($this->client, 'device_category', '/admin/categories/new', [
            'name' => '  Ordinateur portable  ',
            'description' => 'Portables et ultraportables',
            'priceCents' => '12,50',
            'isBulky' => '1',
            'isActive' => '1',
        ]);

        self::assertResponseRedirects('/admin/categories', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorExists('[role="status"]');
        $categories = self::entityManager()->getRepository(DeviceCategory::class)->findAll();
        self::assertCount(1, $categories);
        self::assertSame('Ordinateur portable', $categories[0]->getName());
        self::assertSame(1250, $categories[0]->getPriceCents());
        self::assertTrue($categories[0]->isBulky());
        self::assertTrue($categories[0]->isActive());
    }

    #[TestDox('F11: an empty name and price give 422 with one error per field, nothing saved or logged')]
    public function testAnInvalidFormIsRefusedWithOneErrorPerField(): void
    {
        self::submitForm($this->client, 'device_category', '/admin/categories/new', ['name' => '', 'priceCents' => '']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#device_category_name_error');
        self::assertSelectorExists('#device_category_priceCents_error');
        self::assertSame(0, self::countRows(DeviceCategory::class));
        self::assertSame(0, self::countRows(AdminActionLog::class));
    }

    #[DataProvider('duplicateNameProvider')]
    #[TestDox('F12: a name already taken, whatever the case or the edge spaces, is refused on creation')]
    public function testADuplicateNameIsRefusedOnCreation(string $name): void
    {
        DeviceCategoryFactory::createOne(['name' => 'Ordinateur portable']);

        self::submitForm($this->client, 'device_category', '/admin/categories/new', ['name' => $name, 'priceCents' => '10,00']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#device_category_name_error');
        self::assertSame(1, self::countRows(DeviceCategory::class));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function duplicateNameProvider(): iterable
    {
        yield 'other case' => ['ordinateur portable'];
        yield 'edge spaces' => ['  Ordinateur portable '];
    }

    #[TestDox('F13: renaming a category to a name already taken is refused')]
    public function testRenamingToATakenNameIsRefused(): void
    {
        DeviceCategoryFactory::createOne(['name' => 'Ordinateur portable']);
        $other = DeviceCategoryFactory::createOne(['name' => 'Lave-linge']);

        self::submitForm($this->client, 'device_category', $this->editUrl($other), ['name' => 'ordinateur portable', 'priceCents' => '10,00', 'isActive' => '1']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#device_category_name_error');
        $reloaded = self::reload(DeviceCategory::class, $other->getId());
        self::assertInstanceOf(DeviceCategory::class, $reloaded);
        self::assertSame('Lave-linge', $reloaded->getName());
    }

    #[TestDox('F14: changing only the price does not trigger the uniqueness error')]
    public function testACategoryKeepsItsOwnName(): void
    {
        $category = DeviceCategoryFactory::createOne(['name' => 'Lave-linge', 'priceCents' => 1000]);

        self::submitForm($this->client, 'device_category', $this->editUrl($category), ['name' => 'Lave-linge', 'priceCents' => '15,00', 'isActive' => '1']);

        self::assertResponseRedirects('/admin/categories', Response::HTTP_SEE_OTHER);
        $reloaded = self::reload(DeviceCategory::class, $category->getId());
        self::assertInstanceOf(DeviceCategory::class, $reloaded);
        self::assertSame(1500, $reloaded->getPriceCents());
    }

    #[TestDox('F15: unticking active deactivates the category, which stays editable and can be reactivated')]
    public function testDeactivatingACategory(): void
    {
        $category = DeviceCategoryFactory::createOne(['name' => 'Lave-linge', 'priceCents' => 1000, 'isActive' => true]);

        self::submitForm($this->client, 'device_category', $this->editUrl($category), ['name' => 'Lave-linge', 'priceCents' => '10,00']);

        self::assertResponseRedirects('/admin/categories', Response::HTTP_SEE_OTHER);
        $list = $this->client->followRedirect();
        self::assertSelectorExists('[role="status"]');
        self::assertMatchesRegularExpression('/Lave-linge.*non/u', self::rowTexts($list)[0]);
        $this->client->request('GET', $this->editUrl($category));
        self::assertResponseIsSuccessful();

        self::submitForm($this->client, 'device_category', $this->editUrl($category), ['name' => 'Lave-linge', 'priceCents' => '10,00', 'isActive' => '1']);

        $reloaded = self::reload(DeviceCategory::class, $category->getId());
        self::assertInstanceOf(DeviceCategory::class, $reloaded);
        self::assertTrue($reloaded->isActive());
    }

    #[TestDox('F16: deactivating a category accepted by collection points leaves them untouched')]
    public function testDeactivatingAcceptedCategoryKeepsItOnThePoints(): void
    {
        $category = DeviceCategoryFactory::createOne(['name' => 'Lave-linge', 'priceCents' => 1000]);
        $pointIds = [
            CollectionPointFactory::createOne(['acceptedCategories' => [$category]])->getId(),
            CollectionPointFactory::createOne(['acceptedCategories' => [$category]])->getId(),
        ];

        self::submitForm($this->client, 'device_category', $this->editUrl($category), ['name' => 'Lave-linge', 'priceCents' => '10,00']);

        self::assertResponseRedirects('/admin/categories', Response::HTTP_SEE_OTHER);
        foreach ($pointIds as $pointId) {
            $point = self::reload(CollectionPoint::class, $pointId);
            self::assertInstanceOf(CollectionPoint::class, $point);
            self::assertSame([$category->getId()], $point->getAcceptedCategories()->map(static fn (DeviceCategory $c): ?int => $c->getId())->getValues());
        }
    }

    #[TestDox('F17: an invalid CSRF token is refused and nothing changes')]
    public function testAnInvalidCsrfTokenIsRefused(): void
    {
        $category = DeviceCategoryFactory::createOne(['name' => 'Lave-linge', 'priceCents' => 1000]);

        self::submitForm($this->client, 'device_category', '/admin/categories/new', ['name' => 'Ordinateur', 'priceCents' => '10,00'], token: 'invalid');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::submitForm($this->client, 'device_category', $this->editUrl($category), ['name' => 'Changé', 'priceCents' => '99,00'], token: 'invalid');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        self::assertSame(1, self::countRows(DeviceCategory::class));
        $reloaded = self::reload(DeviceCategory::class, $category->getId());
        self::assertInstanceOf(DeviceCategory::class, $reloaded);
        self::assertSame('Lave-linge', $reloaded->getName());
        self::assertSame(1000, $reloaded->getPriceCents());
    }

    #[TestDox('F18: an unknown category id gives 404')]
    public function testAnUnknownCategoryIsNotFound(): void
    {
        $this->client->request('GET', '/admin/categories');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/categories/999999/edit');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    #[DataProvider('priceProvider')]
    #[TestDox('F21: the price goes from 0,01 € to 10 000 € inclusive')]
    public function testThePriceBounds(string $price, ?int $expectedCents): void
    {
        self::submitForm($this->client, 'device_category', '/admin/categories/new', ['name' => 'Ordinateur', 'priceCents' => $price, 'isActive' => '1']);

        if (null === $expectedCents) {
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
            self::assertSelectorExists('#device_category_priceCents_error');
            self::assertSame(0, self::countRows(DeviceCategory::class));

            return;
        }
        self::assertResponseRedirects('/admin/categories', Response::HTTP_SEE_OTHER);
        $categories = self::entityManager()->getRepository(DeviceCategory::class)->findAll();
        self::assertCount(1, $categories);
        self::assertSame($expectedCents, $categories[0]->getPriceCents());
    }

    /**
     * @return iterable<string, array{string, int|null}>
     */
    public static function priceProvider(): iterable
    {
        yield 'one cent' => ['0,01', 1];
        yield 'ten thousand euros' => ['10000,00', 1_000_000];
        yield 'one cent above the cap' => ['10000,01', null];
        yield 'zero' => ['0', null];
    }

    #[TestDox('F47: creating then editing through HTTP writes two log entries under the logged admin')]
    public function testCreatingThenEditingIsLoggedUnderTheAdmin(): void
    {
        self::submitForm($this->client, 'device_category', '/admin/categories/new', ['name' => 'Ordinateur', 'priceCents' => '12,50', 'isActive' => '1']);
        $category = self::entityManager()->getRepository(DeviceCategory::class)->findAll()[0];
        self::submitForm($this->client, 'device_category', $this->editUrl($category), ['name' => 'Ordinateur', 'priceCents' => '15,00', 'isActive' => '1']);

        $logs = self::adminLogs();
        self::assertCount(2, $logs);
        self::assertSame([AdminAction::from('created'), AdminAction::from('updated')], [$logs[0]->getAction(), $logs[1]->getAction()]);
        foreach ($logs as $log) {
            self::assertSame($this->adminId, $log->getAdmin()->getId());
            self::assertSame('DeviceCategory', $log->getSubjectType());
            self::assertSame($category->getId(), $log->getSubjectId());
        }
        $created = $logs[0]->getChanges();
        self::assertSame(['old' => null, 'new' => 'Ordinateur'], $created['name'] ?? null);
        self::assertSame(['old' => null, 'new' => 1250], $created['priceCents'] ?? null);
        self::assertSame(['priceCents' => ['old' => 1250, 'new' => 1500]], $logs[1]->getChanges());
    }

    #[TestDox('F49: saving without any change shows the success message and writes no log entry')]
    public function testSavingWithoutChangeWritesNoLog(): void
    {
        $category = DeviceCategoryFactory::createOne([
            'name' => 'Lave-linge', 'description' => null, 'priceCents' => 1250, 'isBulky' => false, 'isActive' => true,
        ]);

        $logsBefore = self::countRows(AdminActionLog::class);
        self::submitForm($this->client, 'device_category', $this->editUrl($category), [
            'name' => 'Lave-linge', 'description' => '', 'priceCents' => '12,50', 'isActive' => '1',
        ]);

        self::assertResponseRedirects('/admin/categories', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorExists('[role="status"]');
        self::assertSame($logsBefore, self::countRows(AdminActionLog::class));
    }

    private function editUrl(DeviceCategory $category): string
    {
        return \sprintf('/admin/categories/%d/edit', $category->getId());
    }
}
