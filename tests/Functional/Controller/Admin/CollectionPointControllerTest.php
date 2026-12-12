<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\Admin;

use App\Entity\AdminActionLog;
use App\Entity\CollectionPoint;
use App\Entity\DeviceCategory;
use App\Enum\AdminAction;
use App\Enum\CollectionPointType;
use App\Factory\CollectionPointFactory;
use App\Factory\DeviceCategoryFactory;
use App\Factory\UserFactory;
use App\Geo\Geocoder;
use App\Geo\GeoPoint;
use App\Tests\Functional\AdminTestTrait;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * Collection points, their geocoded address and their accepted categories (US-2).
 */
final class CollectionPointControllerTest extends WebTestCase
{
    use AdminTestTrait;
    use Factories;

    /** Coordinates "A": different from the ones InMemoryGeocoder returns, so they prove the absence of geocoding. */
    private const string LATITUDE_A = '10.0000000';
    private const string LONGITUDE_A = '20.0000000';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->loginUser(UserFactory::new()->admin()->create());
    }

    #[TestDox('F24: the list is paginated by 10, sorted by name, and shows type, city and active')]
    public function testTheListIsPaginatedAndSortedByName(): void
    {
        foreach ([7, 3, 11, 1, 9, 5, 2, 10, 4, 8, 6] as $number) {
            CollectionPointFactory::createOne([
                'name' => \sprintf('Point %02d', $number),
                'type' => CollectionPointType::from('recycling_center'),
                'city' => 'Nantes',
                'isActive' => 11 !== $number,
            ]);
        }

        $first = $this->client->request('GET', '/admin/collection-points');
        $rows = self::rowTexts($first);
        self::assertCount(10, $rows);
        foreach ($rows as $index => $row) {
            self::assertStringStartsWith(\sprintf('Point %02d', $index + 1), $row);
        }
        self::assertStringContainsString('Nantes', $rows[0]);
        self::assertStringContainsString('Centre de recyclage', $rows[0]);
        self::assertStringContainsString('oui', $rows[0]);

        $second = $this->client->request('GET', '/admin/collection-points?page=2');
        $rows = self::rowTexts($second);
        self::assertCount(1, $rows);
        self::assertStringStartsWith('Point 11', $rows[0]);
        self::assertStringContainsString('non', $rows[0]);
    }

    #[TestDox('F25: the search covers the name and the city')]
    public function testTheSearchCoversNameAndCity(): void
    {
        CollectionPointFactory::createOne(['name' => 'Déchetterie Lyon 7e', 'city' => 'Villeurbanne']);
        CollectionPointFactory::createOne(['name' => 'Point Nord', 'city' => 'Lyon']);
        CollectionPointFactory::createOne(['name' => 'Recyclerie Bron', 'city' => 'Bron']);

        $crawler = $this->client->request('GET', '/admin/collection-points?q=Lyon');

        $text = implode('|', self::rowTexts($crawler));
        self::assertCount(2, self::rowTexts($crawler));
        self::assertStringContainsString('Déchetterie Lyon 7e', $text);
        self::assertStringContainsString('Point Nord', $text);
        self::assertStringNotContainsString('Recyclerie Bron', $text);
    }

    #[TestDox('F26: the type filter alone, then combined with the search')]
    public function testTheTypeFilterCombinesWithTheSearch(): void
    {
        $this->createPointsOfEveryType();

        $filtered = self::rowTexts($this->client->request('GET', '/admin/collection-points?type=dechetterie'));
        self::assertCount(2, $filtered);
        self::assertStringContainsString('Déchetterie Lyon', implode('|', $filtered));
        self::assertStringContainsString('Déchetterie Bron', implode('|', $filtered));

        $combined = self::rowTexts($this->client->request('GET', '/admin/collection-points?q=Lyon&type=dechetterie'));
        self::assertCount(1, $combined);
        self::assertStringContainsString('Déchetterie Lyon', $combined[0]);
    }

    #[TestDox('F51: an unknown type is ignored but the search still applies')]
    public function testAnUnknownTypeIsIgnored(): void
    {
        $this->createPointsOfEveryType();

        $all = self::rowTexts($this->client->request('GET', '/admin/collection-points'));
        $unknown = self::rowTexts($this->client->request('GET', '/admin/collection-points?type=foo'));
        self::assertResponseIsSuccessful();
        self::assertSame($all, $unknown);

        $searched = self::rowTexts($this->client->request('GET', '/admin/collection-points?q=Lyon&type=foo'));
        self::assertResponseIsSuccessful();
        self::assertCount(3, $searched);
        foreach ($searched as $row) {
            self::assertStringContainsString('Lyon', $row);
        }
    }

    #[TestDox('F27: a valid form geocodes the address and saves the point with its categories')]
    public function testAValidFormCreatesAGeocodedPoint(): void
    {
        $categories = DeviceCategoryFactory::createMany(2);

        self::submitForm($this->client, 'collection_point', '/admin/collection-points/new', $this->validData($categories));

        self::assertResponseRedirects('/admin/collection-points', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorExists('[role="status"]');
        $points = self::entityManager()->getRepository(CollectionPoint::class)->findAll();
        self::assertCount(1, $points);
        self::assertEquals($this->inMemoryPoint(), $points[0]->getGeoPoint());
        self::assertNull($points[0]->getSource());
        self::assertTrue($points[0]->isActive());
        self::assertEqualsCanonicalizing(
            array_map(static fn ($c): ?int => $c->getId(), $categories),
            $points[0]->getAcceptedCategories()->map(static fn (DeviceCategory $c): ?int => $c->getId())->getValues(),
        );
    }

    #[TestDox('F28: an address not found gives 422 with the message on the street, nothing saved or logged')]
    public function testAnAddressNotFoundIsRefused(): void
    {
        $categories = DeviceCategoryFactory::createMany(1);

        $logsBefore = self::countRows(AdminActionLog::class);
        self::submitForm($this->client, 'collection_point', '/admin/collection-points/new', $this->validData($categories, ['street' => '1 rue introuvable']));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#collection_point_street_error', $this->translate('collection_point.address.not_found'));
        self::assertSame(0, self::countRows(CollectionPoint::class));
        self::assertSame($logsBefore, self::countRows(AdminActionLog::class));
    }

    #[TestDox('F29: an unavailable geocoder gives 422 with a retry-later message, nothing saved or logged')]
    public function testAnUnavailableGeocoderIsRefused(): void
    {
        $categories = DeviceCategoryFactory::createMany(1);

        $logsBefore = self::countRows(AdminActionLog::class);
        self::submitForm($this->client, 'collection_point', '/admin/collection-points/new', $this->validData($categories, ['street' => '1 rue indisponible']));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('main form', $this->translate('collection_point.address.geocoding_unavailable'));
        self::assertSame(0, self::countRows(CollectionPoint::class));
        self::assertSame($logsBefore, self::countRows(AdminActionLog::class));
    }

    #[TestDox('F30: no category and a short postal code give 422 with one error per field')]
    public function testMissingCategoryAndBadPostalCodeAreRefused(): void
    {
        self::submitForm($this->client, 'collection_point', '/admin/collection-points/new', $this->validData([], ['postalCode' => '750']));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#collection_point_acceptedCategories_error');
        self::assertSelectorExists('#collection_point_postalCode_error');
        self::assertSame(0, self::countRows(CollectionPoint::class));
    }

    #[TestDox('F31: changing the street geocodes the point again')]
    public function testChangingTheStreetGeocodesAgain(): void
    {
        $point = $this->pointAtCoordinatesA();

        self::submitForm($this->client, 'collection_point', $this->editUrl($point), $this->dataOf($point, ['street' => '12 rue de la Paix']));

        self::assertResponseRedirects('/admin/collection-points', Response::HTTP_SEE_OTHER);
        $reloaded = self::reload(CollectionPoint::class, $point->getId());
        self::assertInstanceOf(CollectionPoint::class, $reloaded);
        self::assertEquals($this->inMemoryPoint(), $reloaded->getGeoPoint());
    }

    #[TestDox('F32: changing only the opening hours keeps the coordinates')]
    public function testChangingOnlyTheHoursDoesNotGeocode(): void
    {
        $point = $this->pointAtCoordinatesA();

        self::submitForm($this->client, 'collection_point', $this->editUrl($point), $this->dataOf($point, ['openingHours' => 'Lun-Ven 9h-18h']));

        self::assertResponseRedirects('/admin/collection-points', Response::HTTP_SEE_OTHER);
        $reloaded = self::reload(CollectionPoint::class, $point->getId());
        self::assertInstanceOf(CollectionPoint::class, $reloaded);
        self::assertSame('Lun-Ven 9h-18h', $reloaded->getOpeningHours());
        self::assertEquals(new GeoPoint(10.0, 20.0), $reloaded->getGeoPoint());
    }

    #[TestDox('F33: a street not found on edit gives 422 and leaves the point and the log untouched')]
    public function testAFailedGeocodingOnEditKeepsThePoint(): void
    {
        $point = $this->pointAtCoordinatesA();
        $street = $point->getStreet();

        $logsBefore = self::countRows(AdminActionLog::class);
        self::submitForm($this->client, 'collection_point', $this->editUrl($point), $this->dataOf($point, ['street' => '1 rue introuvable']));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#collection_point_street_error');
        $reloaded = self::reload(CollectionPoint::class, $point->getId());
        self::assertInstanceOf(CollectionPoint::class, $reloaded);
        self::assertSame($street, $reloaded->getStreet());
        self::assertEquals(new GeoPoint(10.0, 20.0), $reloaded->getGeoPoint());
        self::assertSame($logsBefore, self::countRows(AdminActionLog::class));
    }

    #[TestDox('F34: an inactive category is offered, flagged inactive, and can be ticked')]
    public function testAnInactiveCategoryCanBeAccepted(): void
    {
        $inactive = DeviceCategoryFactory::createOne(['name' => 'Minitel', 'isActive' => false]);

        $this->client->request('GET', '/admin/collection-points/new');
        self::assertSelectorTextContains('main form', 'Minitel');
        self::assertSelectorTextContains('main form', '(inactive)');

        self::submitForm($this->client, 'collection_point', '/admin/collection-points/new', $this->validData([$inactive]));

        self::assertResponseRedirects('/admin/collection-points', Response::HTTP_SEE_OTHER);
        $point = self::entityManager()->getRepository(CollectionPoint::class)->findAll()[0];
        self::assertSame([$inactive->getId()], $point->getAcceptedCategories()->map(static fn (DeviceCategory $c): ?int => $c->getId())->getValues());
    }

    #[TestDox('F35: two points can share the same name')]
    public function testTwoPointsCanShareTheSameName(): void
    {
        $categories = DeviceCategoryFactory::createMany(1);
        CollectionPointFactory::createOne(['name' => 'Déchetterie centrale']);

        self::submitForm($this->client, 'collection_point', '/admin/collection-points/new', $this->validData($categories, ['name' => 'Déchetterie centrale']));

        self::assertResponseRedirects('/admin/collection-points', Response::HTTP_SEE_OTHER);
        self::assertSame(2, self::entityManager()->getRepository(CollectionPoint::class)->count(['name' => 'Déchetterie centrale']));
    }

    #[TestDox('F36: an unknown collection point id gives 404')]
    public function testAnUnknownPointIsNotFound(): void
    {
        $this->client->request('GET', '/admin/collection-points');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/collection-points/999999/edit');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    #[TestDox('F37: an invalid CSRF token is refused, nothing is saved and the address is not geocoded')]
    public function testAnInvalidCsrfTokenIsRefused(): void
    {
        $categories = DeviceCategoryFactory::createMany(1);
        $point = $this->pointAtCoordinatesA();

        self::submitForm($this->client, 'collection_point', '/admin/collection-points/new', $this->validData($categories), token: 'invalid');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::submitForm($this->client, 'collection_point', $this->editUrl($point), $this->dataOf($point, ['street' => '12 rue de la Paix']), token: 'invalid');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        self::assertSame(1, self::countRows(CollectionPoint::class));
        $reloaded = self::reload(CollectionPoint::class, $point->getId());
        self::assertInstanceOf(CollectionPoint::class, $reloaded);
        self::assertNotSame('12 rue de la Paix', $reloaded->getStreet());
        self::assertEquals(new GeoPoint(10.0, 20.0), $reloaded->getGeoPoint());
    }

    #[TestDox('F48: creating a point through HTTP logs a created entry with the sorted accepted category ids')]
    public function testCreatingAPointIsLogged(): void
    {
        $categories = DeviceCategoryFactory::createMany(2);

        $logsBefore = self::countRows(AdminActionLog::class);
        self::submitForm($this->client, 'collection_point', '/admin/collection-points/new', $this->validData($categories));

        $logs = \array_slice(self::adminLogs(), $logsBefore);
        self::assertCount(1, $logs);
        self::assertSame(AdminAction::from('created'), $logs[0]->getAction());
        self::assertSame('CollectionPoint', $logs[0]->getSubjectType());
        $ids = array_map(static fn ($c): ?int => $c->getId(), $categories);
        sort($ids);
        self::assertSame(['old' => null, 'new' => $ids], $logs[0]->getChanges()['acceptedCategories'] ?? null);
    }

    private function createPointsOfEveryType(): void
    {
        CollectionPointFactory::createOne(['name' => 'Déchetterie Lyon', 'city' => 'Lyon', 'type' => CollectionPointType::from('dechetterie')]);
        CollectionPointFactory::createOne(['name' => 'Déchetterie Bron', 'city' => 'Bron', 'type' => CollectionPointType::from('dechetterie')]);
        CollectionPointFactory::createOne(['name' => 'Recyclage Nord', 'city' => 'Lyon', 'type' => CollectionPointType::from('recycling_center')]);
        CollectionPointFactory::createOne(['name' => 'Apport Sud', 'city' => 'Lyon', 'type' => CollectionPointType::from('drop_off_point')]);
        CollectionPointFactory::createOne(['name' => 'Apport Est', 'city' => 'Bron', 'type' => CollectionPointType::from('drop_off_point')]);
    }

    private function pointAtCoordinatesA(): CollectionPoint
    {
        return CollectionPointFactory::createOne([
            'name' => 'Déchetterie centrale',
            'type' => CollectionPointType::from('dechetterie'),
            'street' => '10 rue de la Paix',
            'postalCode' => '75002',
            'city' => 'Paris',
            'latitude' => self::LATITUDE_A,
            'longitude' => self::LONGITUDE_A,
            'isActive' => true,
        ]);
    }

    /**
     * @param list<DeviceCategory> $categories
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function validData(array $categories, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Déchetterie de Paris',
            'type' => 'dechetterie',
            'street' => '10 rue de la Paix',
            'postalCode' => '75002',
            'city' => 'Paris',
            'openingHours' => 'Lun-Sam 9h-18h',
            'acceptedCategories' => array_map(static fn (DeviceCategory $c): ?int => $c->getId(), $categories),
            'isActive' => '1',
        ], $overrides);
    }

    /**
     * The submitted data that leaves the point as it is, but for the overrides.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function dataOf(CollectionPoint $point, array $overrides): array
    {
        return array_merge([
            'name' => $point->getName(),
            'type' => $point->getType()->value,
            'street' => $point->getStreet(),
            'postalCode' => $point->getPostalCode(),
            'city' => $point->getCity(),
            'openingHours' => $point->getOpeningHours() ?? '',
            'acceptedCategories' => $point->getAcceptedCategories()->map(static fn (DeviceCategory $c): ?int => $c->getId())->getValues(),
            'isActive' => '1',
        ], $overrides);
    }

    private function inMemoryPoint(): GeoPoint
    {
        /** @var Geocoder $geocoder */
        $geocoder = static::getContainer()->get(Geocoder::class);

        return $geocoder->geocode('10 rue de la Paix', '75002', 'Paris');
    }

    private function translate(string $key): string
    {
        /** @var \Symfony\Contracts\Translation\TranslatorInterface $translator */
        $translator = static::getContainer()->get('translator');

        $message = $translator->trans($key, [], 'validators');

        return $message !== $key ? $message : $translator->trans($key, [], 'messages');
    }

    private function editUrl(CollectionPoint $point): string
    {
        return \sprintf('/admin/collection-points/%d/edit', $point->getId());
    }
}
