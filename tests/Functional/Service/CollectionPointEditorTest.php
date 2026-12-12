<?php

declare(strict_types=1);

namespace App\Tests\Functional\Service;

use App\Entity\CollectionPoint;
use App\Entity\DeviceCategory;
use App\Factory\CollectionPointFactory;
use App\Factory\DeviceCategoryFactory;
use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;
use App\Geo\Geocoder;
use App\Geo\GeoPoint;
use App\Service\CollectionPointEditor;
use App\Tests\Functional\AdminTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\set;

/**
 * Geocoding at save time depends on the UnitOfWork's original data: a real database is needed.
 */
final class CollectionPointEditorTest extends KernelTestCase
{
    use AdminTestTrait;
    use Factories;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    #[TestDox('F38: a new point is geocoded, persisted and flushed')]
    public function testANewPointIsGeocodedAndPersisted(): void
    {
        $point = CollectionPointFactory::new()->withoutPersisting()->create([
            'street' => '10 rue de la Paix', 'postalCode' => '75002', 'city' => 'Paris',
            'latitude' => '10.0000000', 'longitude' => '20.0000000',
        ]);

        $this->editor()->save($point);

        self::assertNotNull($point->getId());
        $reloaded = self::reload(CollectionPoint::class, $point->getId());
        self::assertInstanceOf(CollectionPoint::class, $reloaded);
        self::assertEquals($this->inMemoryPoint(), $reloaded->getGeoPoint());
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function addressChangeProvider(): iterable
    {
        yield 'street' => ['street', '12 rue de la Paix'];
        yield 'postal code' => ['postalCode', '75008'];
        yield 'city' => ['city', 'Lutèce'];
    }

    #[DataProvider('addressChangeProvider')]
    #[TestDox('F39: changing the street, the postal code or the city geocodes again')]
    public function testAnAddressChangeGeocodesAgain(string $property, string $value): void
    {
        $point = $this->persistedPointAtCoordinatesA();
        set($point, $property, $value);

        $this->editor()->save($point);

        $reloaded = self::reload(CollectionPoint::class, $point->getId());
        self::assertInstanceOf(CollectionPoint::class, $reloaded);
        self::assertEquals($this->inMemoryPoint(), $reloaded->getGeoPoint());
    }

    /**
     * @return iterable<string, array{\Closure(CollectionPoint, DeviceCategory): void}>
     */
    public static function otherChangeProvider(): iterable
    {
        yield 'opening hours' => [static function (CollectionPoint $p): void {
            set($p, 'openingHours', 'Lun-Ven 9h-12h');
        }];
        yield 'name' => [static function (CollectionPoint $p): void {
            set($p, 'name', 'Autre nom');
        }];
        yield 'accepted categories' => [static function (CollectionPoint $p, DeviceCategory $c): void {
            $p->getAcceptedCategories()->add($c);
        }];
        yield 'active flag' => [static function (CollectionPoint $p): void {
            set($p, 'isActive', false);
        }];
    }

    /**
     * @param \Closure(CollectionPoint, DeviceCategory): void $change
     */
    #[DataProvider('otherChangeProvider')]
    #[TestDox('F39: changing the hours, the name, the categories or the active flag does not geocode')]
    public function testOtherChangesDoNotGeocode(\Closure $change): void
    {
        $point = $this->persistedPointAtCoordinatesA();
        $change($point, DeviceCategoryFactory::createOne());

        $this->editor()->save($point);

        $reloaded = self::reload(CollectionPoint::class, $point->getId());
        self::assertInstanceOf(CollectionPoint::class, $reloaded);
        self::assertEquals(new GeoPoint(10.0, 20.0), $reloaded->getGeoPoint());
    }

    /**
     * @return iterable<string, array{string, class-string<\Throwable>}>
     */
    public static function failingStreetProvider(): iterable
    {
        yield 'not found' => ['1 rue introuvable', AddressNotFound::class];
        yield 'unavailable' => ['1 rue indisponible', GeocodingUnavailable::class];
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('failingStreetProvider')]
    #[TestDox('F39: a geocoder exception bubbles up and a new point is not persisted')]
    public function testAGeocoderExceptionBubblesUpForANewPoint(string $street, string $exception): void
    {
        $point = CollectionPointFactory::new()->withoutPersisting()->create(['street' => $street]);
        $before = self::countRows(CollectionPoint::class);

        try {
            $this->editor()->save($point);
            self::fail('The geocoder exception should bubble up.');
        } catch (\Throwable $thrown) {
            self::assertInstanceOf($exception, $thrown);
        }

        self::assertSame($before, self::countRows(CollectionPoint::class));
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('failingStreetProvider')]
    #[TestDox('F39: a geocoder exception bubbles up when an existing point changes its street')]
    public function testAGeocoderExceptionBubblesUpForAnExistingPoint(string $street, string $exception): void
    {
        $point = $this->persistedPointAtCoordinatesA();
        set($point, 'street', $street);

        $this->expectException($exception);

        $this->editor()->save($point);
    }

    private function persistedPointAtCoordinatesA(): CollectionPoint
    {
        $created = CollectionPointFactory::createOne([
            'street' => '10 rue de la Paix', 'postalCode' => '75002', 'city' => 'Paris',
            'latitude' => '10.0000000', 'longitude' => '20.0000000',
        ]);
        $point = self::reload(CollectionPoint::class, $created->getId());
        self::assertInstanceOf(CollectionPoint::class, $point);

        return $point;
    }

    private function editor(): CollectionPointEditor
    {
        /** @var CollectionPointEditor $editor */
        $editor = static::getContainer()->get(CollectionPointEditor::class);

        return $editor;
    }

    private function inMemoryPoint(): GeoPoint
    {
        /** @var Geocoder $geocoder */
        $geocoder = static::getContainer()->get(Geocoder::class);

        return $geocoder->geocode('10 rue de la Paix', '75002', 'Paris');
    }
}
