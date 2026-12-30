<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\PickupRequest;

use App\Entity\DeviceCategory;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PickupStatus;
use App\Factory\DeviceCategoryFactory;
use App\Factory\PickupItemFactory;
use App\Factory\PickupRequestFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\FreshClientTrait;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bridge\Doctrine\DataCollector\DoctrineDataCollector;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Zenstruck\Foundry\Test\Factories;

/**
 * "Mes demandes": the requester's paginated, filterable list (spec 003, US-1 and US-2).
 * One list row per request (`tbody tr`); field errors carry the id `<field>_error`.
 */
final class MyPickupRequestsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use FreshClientTrait;
    use PickupRequestTestTrait;

    private KernelBrowser $client;

    private static int $referenceCounter = 0;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        $this->client = self::createClientWithFreshIp();
        $this->client->disableReboot();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function listUrlProvider(): iterable
    {
        yield 'list' => ['/requests'];
        yield 'filtered second page' => ['/requests?status=published&page=2'];
    }

    #[DataProvider('listUrlProvider')]
    #[TestDox('F8: an anonymous visitor is redirected to the login')]
    public function testAnonymousIsRedirectedToTheLogin(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseRedirects('/login');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function accountProvider(): iterable
    {
        yield 'verified requester' => ['verified'];
        yield 'requester who is also a collector' => ['collector'];
        yield 'unverified requester' => ['unverified'];
    }

    #[DataProvider('accountProvider')]
    #[TestDox('F9: the list holds the requester\'s own requests, drafts included, never another user\'s')]
    public function testListIsBoundedToTheRequester(string $account): void
    {
        $factory = match ($account) {
            'collector' => UserFactory::new()->collector(),
            'unverified' => UserFactory::new()->unverified(),
            default => UserFactory::new(),
        };
        $a = $factory->create();
        $b = UserFactory::createOne();
        self::listed($a, '2027-01-02 10:00:00', PickupStatus::Published, ['reference' => 'PH-AAAAAAAA', 'city' => 'Lyon']);
        self::listed($a, '2027-01-01 10:00:00', PickupStatus::Draft);
        self::listed($b, '2027-01-03 10:00:00', PickupStatus::Published, ['reference' => 'PH-BBBBBBBB', 'city' => 'Marseille']);
        $this->client->loginUser($a);

        $crawler = $this->client->request('GET', '/requests');

        self::assertResponseIsSuccessful();
        self::assertCount(2, self::rowTexts($crawler));
        self::assertStringContainsString('PH-AAAAAAAA', self::pageText($this->client));
        self::assertStringNotContainsString('PH-BBBBBBBB', self::pageText($this->client));
        self::assertStringNotContainsString('Marseille', self::pageText($this->client));
    }

    #[TestDox('F10: a published request row shows reference, date, device count, categories, city, status and a link out of the frame')]
    public function testPublishedRowContent(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $request = self::publishedRequest($user, $laptop, $screen, ['reference' => 'PH-AAAAAAAA', 'createdAt' => self::frozenNow()]);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests');

        $rows = self::rowTexts($crawler);
        self::assertCount(1, $rows);
        $row = $rows[0];
        self::assertStringContainsString('PH-AAAAAAAA', $row);
        self::assertStringContainsString('04/01/2027', $row);
        self::assertStringContainsString('3 appareils', $row);
        self::assertSame(1, substr_count($row, 'Ordinateur portable'));
        self::assertSame(1, substr_count($row, 'Écran'));
        self::assertStringContainsString('Lyon', $row);
        self::assertStringContainsString('Publiée', $row);
        $link = $crawler->filter('tbody tr')->selectLink('Voir le détail');
        self::assertCount(1, $link);
        self::assertSame(\sprintf('/requests/%d', $request->getId()), $link->attr('href'));
        self::assertSame('_top', $link->attr('data-turbo-frame'));
    }

    #[TestDox('F11: draft rows say "Brouillon", show no reference, and resume at the current step')]
    public function testDraftRows(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $noAddress = ['street' => null, 'postalCode' => null, 'city' => null, 'latitude' => null, 'longitude' => null];
        $empty = PickupRequestFactory::createOne($noAddress + [
            'requester' => $user, 'createdAt' => new \DateTimeImmutable('2027-01-04 08:00:00', new \DateTimeZone('Europe/Paris')),
        ]);
        $stepOne = self::stepOneDraft($user, $laptop, ['createdAt' => new \DateTimeImmutable('2027-01-04 09:00:00', new \DateTimeZone('Europe/Paris'))]);
        $complete = self::completeDraft($user, $laptop, $screen, false, ['createdAt' => new \DateTimeImmutable('2027-01-04 10:00:00', new \DateTimeZone('Europe/Paris'))]);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests');

        $rows = self::rowTexts($crawler);
        self::assertCount(3, $rows);
        $expected = [
            [$complete, '3 appareils', 'Lyon', 'summary'],
            [$stepOne, '1 appareil', null, 'location'],
            [$empty, '0 appareil', null, 'items'],
        ];
        foreach ($expected as $index => [$request, $count, $city, $step]) {
            self::assertStringContainsString('Brouillon', $rows[$index]);
            self::assertStringNotContainsString('PH-', $rows[$index]);
            self::assertStringContainsString('04/01/2027', $rows[$index]);
            self::assertStringContainsString($count, $rows[$index]);
            if (null === $city) {
                self::assertStringNotContainsString('Lyon', $rows[$index]);
            } else {
                self::assertStringContainsString($city, $rows[$index]);
            }
            $row = $crawler->filter('tbody tr')->eq($index);
            $resume = $row->selectLink('Reprendre');
            self::assertCount(1, $resume);
            self::assertSame(\sprintf('/requests/%d/%s', $request->getId(), $step), $resume->attr('href'));
            self::assertSame('_top', $resume->attr('data-turbo-frame'));
            self::assertCount(0, $row->selectLink('Voir le détail'));
        }
    }

    #[TestDox('F12: the list is sorted newest first, 10 per page, and a page beyond the last is an empty 200')]
    public function testPagination(): void
    {
        $user = UserFactory::createOne();
        $references = [];
        for ($i = 1; $i <= 12; ++$i) {
            $references[$i] = \sprintf('PH-%08d', $i);
            self::listed($user, \sprintf('2026-12-%02d 10:00:00', $i), PickupStatus::Published, ['reference' => $references[$i]]);
        }
        $this->client->loginUser($user);

        $first = self::rowTexts($this->client->request('GET', '/requests'));
        $second = self::rowTexts($this->client->request('GET', '/requests?page=2'));
        $beyond = $this->client->request('GET', '/requests?page=5');

        self::assertCount(10, $first);
        foreach (range(12, 3) as $position => $number) {
            self::assertStringContainsString($references[$number], $first[$position]);
        }
        self::assertCount(2, $second);
        self::assertStringContainsString($references[2], $second[0]);
        self::assertStringContainsString($references[1], $second[1]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertCount(0, self::rowTexts($beyond));
    }

    #[TestDox('F13: filters stay in the pagination links and in the form fields, and the next page respects them')]
    public function testFiltersSurviveThePagination(): void
    {
        ['screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        for ($i = 1; $i <= 12; ++$i) {
            self::listed($user, \sprintf('2027-01-%02d 10:00:00', $i), PickupStatus::Published, [], $screen);
        }
        for ($i = 1; $i <= 3; ++$i) {
            self::listed($user, \sprintf('2027-01-%02d 11:00:00', $i), PickupStatus::Closed, [], $screen);
        }
        self::listed($user, '2026-12-20 10:00:00', PickupStatus::Published, [], $screen);
        self::listed($user, '2027-02-10 10:00:00', PickupStatus::Published, [], $screen);
        $this->client->loginUser($user);
        $query = \sprintf('status=published&from=2027-01-01&to=2027-01-31&category=%d', $screen->getId());

        $crawler = $this->client->request('GET', '/requests?'.$query);

        self::assertCount(10, self::rowTexts($crawler));
        $next = $crawler->filter('a[href*="page=2"]');
        self::assertGreaterThan(0, $next->count());
        $href = (string) $next->first()->attr('href');
        foreach (['status=published', 'from=2027-01-01', 'to=2027-01-31', 'category='.$screen->getId()] as $part) {
            self::assertStringContainsString($part, $href);
        }
        self::assertSame('published', $crawler->filter('[name="status"] option[selected]')->attr('value'));
        self::assertSame('2027-01-01', $crawler->filter('input[name="from"]')->attr('value'));
        self::assertSame('2027-01-31', $crawler->filter('input[name="to"]')->attr('value'));
        self::assertSame((string) $screen->getId(), $crawler->filter('[name="category"] option[selected]')->attr('value'));

        $page2 = self::rowTexts($this->client->request('GET', html_entity_decode($href)));

        self::assertCount(2, $page2);
        foreach ($page2 as $row) {
            self::assertStringContainsString('Publiée', $row);
        }
    }

    /**
     * @return iterable<string, array{PickupStatus, string}>
     */
    public static function statusProvider(): iterable
    {
        yield 'draft' => [PickupStatus::Draft, 'Brouillon'];
        yield 'published' => [PickupStatus::Published, 'Publiée'];
        yield 'accepted' => [PickupStatus::Accepted, 'Acceptée'];
        yield 'cancelled' => [PickupStatus::Cancelled, 'Annulée'];
    }

    #[DataProvider('statusProvider')]
    #[TestDox('F14: the status filter lists only the requests of that status')]
    public function testStatusFilter(PickupStatus $status, string $label): void
    {
        $user = UserFactory::createOne();
        foreach (PickupStatus::cases() as $index => $case) {
            self::listed($user, \sprintf('2027-01-%02d 10:00:00', $index + 1), $case);
        }
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests?status='.$status->value);

        $rows = self::rowTexts($crawler);
        self::assertCount(1, $rows);
        self::assertStringContainsString($label, $rows[0]);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function dateBoundsProvider(): iterable
    {
        yield 'both bounds' => ['from=2027-01-05&to=2027-01-05', ['PH-00000002', 'PH-00000003']];
        yield 'from only' => ['from=2027-01-05', ['PH-00000002', 'PH-00000003', 'PH-00000004']];
        yield 'to only' => ['to=2027-01-05', ['PH-00000001', 'PH-00000002', 'PH-00000003']];
    }

    /**
     * @param list<string> $expectedReferences
     */
    #[DataProvider('dateBoundsProvider')]
    #[TestDox('F15: the date filter is inclusive and shows no error')]
    public function testDateFilter(string $query, array $expectedReferences): void
    {
        $user = UserFactory::createOne();
        foreach (['2027-01-04 23:59:59', '2027-01-05 00:00:00', '2027-01-05 23:30:00', '2027-01-06 00:00:00'] as $index => $createdAt) {
            self::listed($user, $createdAt, PickupStatus::Published, ['reference' => \sprintf('PH-%08d', $index + 1)]);
        }
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests?'.$query);

        self::assertResponseIsSuccessful();
        $text = self::pageText($this->client);
        foreach (['PH-00000001', 'PH-00000002', 'PH-00000003', 'PH-00000004'] as $reference) {
            if (\in_array($reference, $expectedReferences, true)) {
                self::assertStringContainsString($reference, $text);
            } else {
                self::assertStringNotContainsString($reference, $text);
            }
        }
        self::assertCount(\count($expectedReferences), self::rowTexts($crawler));
        self::assertCount(0, $crawler->filter('[id$="_error"]'));
    }

    #[TestDox('F16: the category options are those of the requester\'s requests, sorted by name, and the filter applies')]
    public function testCategoryFilter(): void
    {
        ['screen' => $screen] = self::createCategories();
        $oldTv = DeviceCategoryFactory::createOne(['name' => 'Ancienne TV']);
        $printer = DeviceCategoryFactory::createOne(['name' => 'Imprimante']);
        DeviceCategoryFactory::createOne(['name' => 'Tablette']);
        $user = UserFactory::createOne();
        $other = UserFactory::createOne();
        self::listed($user, '2027-01-01 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000001'], $screen);
        self::listed($user, '2027-01-02 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000002'], $oldTv);
        self::listed($user, '2027-01-03 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000003'], $screen);
        self::listed($other, '2027-01-03 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000009'], $printer);
        $oldTv->setIsActive(false);
        self::entityManager()->flush();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests');

        $options = $crawler->filter('[name="category"] option')->each(static fn (Crawler $option): string => trim($option->text()));
        $options = array_values(array_filter($options, static fn (string $label): bool => '' !== $label && !str_contains(mb_strtolower($label), 'toutes') && !str_contains(mb_strtolower($label), 'tous')));
        self::assertSame(['Ancienne TV', 'Écran'], $options);

        $onScreen = self::rowTexts($this->client->request('GET', '/requests?category='.$screen->getId()));
        self::assertCount(2, $onScreen);

        $onTv = self::rowTexts($this->client->request('GET', '/requests?category='.$oldTv->getId()));
        self::assertCount(1, $onTv);
        self::assertStringContainsString('Ancienne TV', $onTv[0]);
    }

    #[TestDox('F17: status, dates and category combine with AND, and each removed filter widens the result')]
    public function testFiltersCombine(): void
    {
        ['screen' => $screen] = self::createCategories();
        $tablet = DeviceCategoryFactory::createOne(['name' => 'Tablette']);
        $user = UserFactory::createOne();
        self::listed($user, '2027-01-05 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000001'], $screen);
        self::listed($user, '2027-01-05 11:00:00', PickupStatus::Cancelled, ['reference' => 'PH-00000002'], $screen);
        self::listed($user, '2027-01-20 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000003'], $screen);
        self::listed($user, '2027-01-05 12:00:00', PickupStatus::Published, ['reference' => 'PH-00000004'], $tablet);
        self::listed($user, '2027-01-01 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000005'], $screen);
        $this->client->loginUser($user);
        $all = ['status' => 'published', 'from' => '2027-01-05', 'to' => '2027-01-06', 'category' => (string) $screen->getId()];

        self::assertCount(1, self::rowTexts($this->client->request('GET', '/requests?'.http_build_query($all))));
        foreach (['status', 'from', 'to', 'category'] as $removed) {
            $query = array_diff_key($all, [$removed => true]);
            $count = \count(self::rowTexts($this->client->request('GET', '/requests?'.http_build_query($query))));
            self::assertGreaterThan(1, $count, \sprintf('Removing "%s" must widen the result.', $removed));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedDateProvider(): iterable
    {
        yield 'impossible date' => ['from=2027-13-45', 'from_error'];
        yield 'not a date' => ['from=abc', 'from_error'];
        yield 'wrong format on to' => ['to=05/01/2027', 'to_error'];
        yield 'one valid bound, one malformed' => ['from=abc&to=2027-01-05', 'from_error'];
    }

    #[DataProvider('malformedDateProvider')]
    #[TestDox('F18: a malformed date shows an error on its field, ignores the whole date filter, keeps the status filter')]
    public function testMalformedDate(string $dates, string $errorId): void
    {
        $user = UserFactory::createOne();
        self::listed($user, '2027-01-05 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000001']);
        self::listed($user, '2026-12-01 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000002']);
        self::listed($user, '2027-01-20 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000003']);
        self::listed($user, '2027-01-05 11:00:00', PickupStatus::Draft);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests?status=published&'.$dates);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertCount(1, $crawler->filter('#'.$errorId));
        self::assertCount(3, self::rowTexts($crawler));
    }

    #[TestDox('F19: "from" after "to" shows the range message on "to", ignores both bounds, keeps the category')]
    public function testInvertedRange(): void
    {
        ['screen' => $screen] = self::createCategories();
        $tablet = DeviceCategoryFactory::createOne(['name' => 'Tablette']);
        $user = UserFactory::createOne();
        self::listed($user, '2027-01-04 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000001'], $screen);
        self::listed($user, '2027-01-07 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000002'], $screen);
        self::listed($user, '2027-01-05 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000003'], $tablet);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests?from=2027-01-06&to=2027-01-05&category='.$screen->getId());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertCount(1, $crawler->filter('#to_error'));
        self::assertCount(2, self::rowTexts($crawler));
        $text = self::pageText($this->client);
        self::assertStringContainsString('PH-00000001', $text);
        self::assertStringContainsString('PH-00000002', $text);
        self::assertStringNotContainsString('PH-00000003', $text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownValueProvider(): iterable
    {
        yield 'unknown status' => ['status=unknown'];
        yield 'empty status' => ['status='];
        yield 'unknown category id' => ['category=999999'];
        yield 'non numeric category' => ['category=abc'];
        yield 'category of another user only' => ['category={otherCategory}'];
    }

    #[DataProvider('unknownValueProvider')]
    #[TestDox('F20: an unknown status or category is ignored: no error, all own requests, none of another user')]
    public function testUnknownValuesAreIgnored(string $query): void
    {
        ['screen' => $screen] = self::createCategories();
        $printer = DeviceCategoryFactory::createOne(['name' => 'Imprimante']);
        $user = UserFactory::createOne();
        $other = UserFactory::createOne();
        self::listed($user, '2027-01-01 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000001'], $screen);
        self::listed($user, '2027-01-02 10:00:00', PickupStatus::Draft);
        self::listed($other, '2027-01-03 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000009'], $printer);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests?'.str_replace('{otherCategory}', (string) $printer->getId(), $query));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertCount(2, self::rowTexts($crawler));
        self::assertStringNotContainsString('PH-00000009', self::pageText($this->client));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyListUrlProvider(): iterable
    {
        yield 'no filter' => ['/requests'];
        yield 'filters on an empty account' => ['/requests?status=published'];
    }

    #[DataProvider('emptyListUrlProvider')]
    #[TestDox('F21: a requester with no request sees "aucune demande" and a link to create one, without the clear-filters link')]
    public function testEmptyAccount(string $url): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        $main = $crawler->filter('main');
        self::assertStringContainsString('aucune demande', mb_strtolower(self::pageText($this->client)));
        self::assertStringNotContainsString('aucune demande ne correspond', mb_strtolower(self::pageText($this->client)));
        $create = $main->selectLink('Nouvelle demande');
        self::assertCount(1, $create);
        self::assertSame('/requests/new', $create->attr('href'));
        self::assertCount(0, $main->selectLink('Effacer les filtres'));
    }

    #[TestDox('F21: filters that keep nothing say "aucune demande ne correspond" with a clear-filters link')]
    public function testNoMatchingRequest(): void
    {
        $user = UserFactory::createOne();
        self::listed($user, '2027-01-02 10:00:00', PickupStatus::Published, ['reference' => 'PH-00000001']);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests?status=closed');

        self::assertResponseIsSuccessful();
        $main = $crawler->filter('main');
        self::assertStringContainsString('aucune demande ne correspond', mb_strtolower(self::pageText($this->client)));
        $clear = $main->selectLink('Effacer les filtres');
        self::assertCount(1, $clear);
        self::assertSame('/requests', $clear->attr('href'));
        self::assertCount(0, $main->selectLink('Nouvelle demande'));
    }

    #[TestDox('F22: the header of a signed-in user links "Mes demandes", an anonymous visitor has none')]
    public function testMenuLink(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertCount(0, $crawler->filter('header a[href="/requests"]'));

        $this->client->loginUser(UserFactory::createOne());
        $crawler = $this->client->request('GET', '/');

        $link = $crawler->filter('header a[href="/requests"]');
        self::assertCount(1, $link);
        self::assertSame('Mes demandes', trim($link->text()));
        self::assertNull($link->attr('aria-current'));
    }

    #[TestDox('F22: on the list page the "Mes demandes" link is the current page')]
    public function testMenuLinkIsCurrentOnTheList(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $crawler = $this->client->request('GET', '/requests');

        self::assertSame('page', $crawler->filter('header a[href="/requests"]')->attr('aria-current'));
    }

    #[TestDox('F23: the number of queries of the list does not depend on the number of requests or devices')]
    public function testListQueryCountIsConstant(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $small = UserFactory::createOne();
        foreach ([1, 2] as $i) {
            self::listed($small, \sprintf('2027-01-%02d 10:00:00', $i), PickupStatus::Published);
        }
        $large = UserFactory::createOne();
        for ($i = 1; $i <= 10; ++$i) {
            $request = self::listed($large, \sprintf('2027-01-%02d 10:00:00', $i + 5), PickupStatus::Published, [], $laptop);
            PickupItemFactory::createOne(['pickupRequest' => $request, 'deviceCategory' => $laptop]);
            PickupItemFactory::createOne(['pickupRequest' => $request, 'deviceCategory' => $screen]);
        }
        self::listed($large, '2027-01-01 10:00:00', PickupStatus::Draft);

        $this->client->loginUser($small);
        $this->client->request('GET', '/requests');
        $smallCount = $this->queryCount('/requests');
        $this->client->loginUser($large);
        $largeCount = $this->queryCount('/requests');

        self::assertSame($smallCount, $largeCount);
    }

    private function queryCount(string $url): int
    {
        $this->client->enableProfiler();
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $profile = $this->client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        /** @var DoctrineDataCollector $collector */
        $collector = $profile->getCollector('db');

        return $collector->getQueryCount();
    }

    /**
     * A request of the list: one item of $category (a fresh one by default), a `PH-` reference
     * unless it is a draft, created at $createdAt (Europe/Paris).
     *
     * @param array<string, mixed> $attributes
     */
    private static function listed(User $user, string $createdAt, PickupStatus $status, array $attributes = [], ?DeviceCategory $category = null): PickupRequest
    {
        $reference = PickupStatus::Draft === $status ? null : \sprintf('PH-X%07d', ++self::$referenceCounter);
        $request = PickupRequestFactory::createOne($attributes + [
            'requester' => $user,
            'status' => $status,
            'reference' => $reference,
            'createdAt' => new \DateTimeImmutable($createdAt, new \DateTimeZone('Europe/Paris')),
        ]);
        PickupItemFactory::createOne([
            'pickupRequest' => $request,
            'deviceCategory' => $category ?? DeviceCategoryFactory::createOne(),
        ]);

        return $request;
    }
}
