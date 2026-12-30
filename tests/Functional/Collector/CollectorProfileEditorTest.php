<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collector;

use App\Collector\CollectorProfileEditor;
use App\Collector\Exception\AlreadyApplied;
use App\Dto\CollectorApplicationData;
use App\Enum\VehicleType;
use App\Factory\UserFactory;
use App\Geo\Geocoder;
use App\Geo\GeoPoint;
use App\Repository\CollectorProfileRepository;
use App\Tests\Functional\CollectorTestTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\TestDox;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class CollectorProfileEditorTest extends KernelTestCase
{
    use CollectorTestTrait;
    use Factories;

    #[TestDox('F10: a second application of the same account is refused and keeps a single profile')]
    public function testASecondApplicationIsRefused(): void
    {
        self::bootKernel();
        $user = UserFactory::createOne();
        $editor = static::getContainer()->get(CollectorProfileEditor::class);
        $editor->apply($user, self::data());

        try {
            $editor->apply($user, self::data());
            self::fail('The second application should be refused.');
        } catch (AlreadyApplied) {
        }

        self::assertSame(1, self::profileCount((int) $user->getId()));
    }

    #[TestDox('F10: a profile inserted during the geocoding gives AlreadyApplied, not a Doctrine error')]
    public function testAConcurrentApplicationIsRefused(): void
    {
        self::bootKernel();
        $user = UserFactory::createOne();
        $userId = (int) $user->getId();
        $connection = static::getContainer()->get(Connection::class);
        $geocoder = new class($connection, $userId) implements Geocoder {
            public function __construct(
                private readonly Connection $connection,
                private readonly int $userId,
            ) {
            }

            public function geocode(string $street, string $postalCode, string $city): GeoPoint
            {
                return new GeoPoint(48.8566, 2.3522);
            }

            public function geocodeCity(string $postalCode, string $city): GeoPoint
            {
                $this->connection->insert('collector_profile', [
                    'user_id' => $this->userId,
                    'status' => 'pending',
                    'siret' => '55208131766522',
                    'vehicle_type' => 'van',
                    'radius_km' => 20,
                    'base_postal_code' => '69002',
                    'base_city' => 'Lyon',
                    'base_latitude' => '45.7640000',
                    'base_longitude' => '4.8357000',
                    'applied_at' => '2027-01-04 09:59:59',
                    'charter_accepted_at' => '2027-01-04 09:59:59',
                ]);

                return new GeoPoint(48.8566, 2.3522);
            }
        };
        $editor = new CollectorProfileEditor(
            $geocoder,
            static::getContainer()->get(CollectorProfileRepository::class),
            self::entityManager(),
            static::getContainer()->get(ClockInterface::class),
        );

        try {
            $editor->apply($user, self::data());
            self::fail('The concurrent application should be refused.');
        } catch (AlreadyApplied) {
        }

        self::assertSame(1, self::profileCount($userId));
    }

    private static function data(): CollectorApplicationData
    {
        $data = new CollectorApplicationData();
        $data->postalCode = '75002';
        $data->city = 'Paris';
        $data->radiusKm = 10;
        $data->vehicleType = VehicleType::Car;
        $data->siret = self::SIRET;
        $data->charterAccepted = true;

        return $data;
    }

    /** Read by DBAL: the entity manager is closed after a unique constraint violation. */
    private static function profileCount(int $userId): int
    {
        $count = static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM collector_profile WHERE user_id = ?', [$userId]);
        self::assertIsNumeric($count);

        return (int) $count;
    }
}
