<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\Admin;

use App\Entity\AdminActionLog;
use App\Entity\CollectionPoint;
use App\Entity\DeviceCategory;
use App\Entity\User;
use App\Factory\DeviceCategoryFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\CollectorTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * The administration is reserved to ROLE_ADMIN (FR-1, US-4).
 */
final class AdminAccessTest extends WebTestCase
{
    use CollectorTestTrait;
    use Factories;

    /**
     * @return iterable<string, array{string}>
     */
    public static function adminUrlProvider(): iterable
    {
        yield 'dashboard' => ['/admin'];
        yield 'categories' => ['/admin/categories'];
        yield 'new category' => ['/admin/categories/new'];
        yield 'edit category' => ['/admin/categories/1/edit'];
        yield 'collection points' => ['/admin/collection-points'];
        yield 'new collection point' => ['/admin/collection-points/new'];
        yield 'edit collection point' => ['/admin/collection-points/1/edit'];
        // 007 F1
        yield 'collectors' => ['/admin/collectors'];
        yield 'collector profile' => ['/admin/collectors/1'];
        yield 'reject a collector' => ['/admin/collectors/1/reject'];
        yield 'withdraw a collector' => ['/admin/collectors/1/withdraw'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function roleAndUrlProvider(): iterable
    {
        foreach (['user', 'collector'] as $role) {
            foreach (self::adminUrlProvider() as $label => [$url]) {
                yield \sprintf('%s on %s', $role, $label) => [$role, $url];
            }
        }
    }

    #[DataProvider('adminUrlProvider')]
    #[TestDox('F1: an anonymous visitor is redirected to the login')]
    public function testAnonymousIsRedirectedToTheLogin(string $url): void
    {
        $client = self::createClient();

        $client->request('GET', $url);

        self::assertResponseRedirects('/login');
    }

    #[DataProvider('roleAndUrlProvider')]
    #[TestDox('F2: a user or a collector gets 403 on every admin page')]
    public function testNonAdminsGetForbidden(string $role, string $url): void
    {
        $client = self::createClient();
        $client->loginUser($this->accountWithRole($role));

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[TestDox('F3: a ROLE_USER posting valid data gets 403, nothing is saved or logged')]
    public function testAUserCannotPostToTheAdmin(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());
        $category = DeviceCategoryFactory::createOne(['name' => 'Lave-linge', 'priceCents' => 1000]);

        $client->request('POST', '/admin/categories/new', ['device_category' => [
            'name' => 'Ordinateur', 'priceCents' => '12,50', 'isActive' => '1',
        ]]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $client->request('POST', '/admin/collection-points/new', ['collection_point' => [
            'name' => 'Point', 'type' => 'dechetterie', 'street' => '10 rue de la Paix', 'postalCode' => '75002',
            'city' => 'Paris', 'acceptedCategories' => [$category->getId()], 'isActive' => '1',
        ]]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $client->request('POST', \sprintf('/admin/categories/%d/edit', $category->getId()), ['device_category' => [
            'name' => 'Changé', 'priceCents' => '99,00', 'isActive' => '1',
        ]]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        self::assertSame(1, self::countRows(DeviceCategory::class));
        self::assertSame(0, self::countRows(CollectionPoint::class));
        $reloaded = self::reload(DeviceCategory::class, $category->getId());
        self::assertInstanceOf(DeviceCategory::class, $reloaded);
        self::assertSame('Lave-linge', $reloaded->getName());
        self::assertSame(1000, $reloaded->getPriceCents());
        self::assertSame(0, self::countRows(AdminActionLog::class));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function decisionProvider(): iterable
    {
        yield 'approve' => ['approve', false];
        yield 'reject' => ['reject', false];
        yield 'withdraw' => ['withdraw', true];
    }

    #[DataProvider('decisionProvider')]
    #[TestDox('007 F1: a ROLE_USER posting a decision gets 403, profile, roles and log stay intact')]
    public function testAUserCannotDecideOnACollector(string $decision, bool $approved): void
    {
        $client = self::createClient();
        $candidate = $approved ? UserFactory::new()->collector()->create() : UserFactory::createOne();
        $profile = self::profileInLyon($candidate, [], $approved);
        $before = [self::profileState($candidate), self::reloadProfile($candidate)->getUser()->getRoles()];
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', \sprintf('/admin/collectors/%d/%s', $profile->getId(), $decision), [
            '_token' => 'csrf-token',
            'collector_rejection' => ['reason' => 'Motif', '_token' => 'csrf-token'],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame($before, [self::profileState($candidate), self::reloadProfile($candidate)->getUser()->getRoles()]);
        self::assertSame(0, self::countRows(AdminActionLog::class));
    }

    #[TestDox('F4: /admin redirects an administrator to the categories')]
    public function testAdminDashboardRedirectsToTheCategories(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/admin');

        self::assertResponseRedirects('/admin/categories');
    }

    #[DataProvider('headerProvider')]
    #[TestDox('F5: the Administration link is shown to administrators only')]
    public function testTheAdministrationLinkIsShownToAdministratorsOnly(string $role, bool $visible): void
    {
        $client = self::createClient();
        $client->loginUser($this->accountWithRole($role));

        $client->request('GET', '/');

        self::assertCount($visible ? 1 : 0, $client->getCrawler()->filter('header a[href="/admin"]'));
        if ($visible) {
            self::assertSelectorTextContains('header a[href="/admin"]', 'Administration');
        }
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function headerProvider(): iterable
    {
        yield 'admin' => ['admin', true];
        yield 'user' => ['user', false];
        yield 'collector' => ['collector', false];
    }

    private function accountWithRole(string $role): User
    {
        return match ($role) {
            'admin' => UserFactory::new()->admin()->create(),
            'collector' => UserFactory::new()->collector()->create(),
            default => UserFactory::createOne(),
        };
    }
}
