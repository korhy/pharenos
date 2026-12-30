<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collector;

use App\Collector\CollectorProfileEditor;
use App\Collector\Exception\AlreadyApplied;
use App\Collector\Exception\SiretAlreadyUsed;
use App\Dto\CollectorApplicationData;
use App\Enum\VehicleType;
use App\Factory\UserFactory;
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
        $editor = self::editorWithConcurrentProfile($userId, '55208131766522');

        try {
            $editor->apply($user, self::data());
            self::fail('The concurrent application should be refused.');
        } catch (AlreadyApplied) {
        }

        self::assertSame(1, self::profileCount($userId));
    }

    #[TestDox('F11: a SIRET taken by another account during the geocoding gives SiretAlreadyUsed')]
    public function testAConcurrentApplicationWithTheSameSiretIsRefused(): void
    {
        self::bootKernel();
        $user = UserFactory::createOne();
        $userId = (int) $user->getId();
        $otherId = (int) UserFactory::createOne()->getId();
        $editor = self::editorWithConcurrentProfile($otherId, self::SIRET);

        try {
            $editor->apply($user, self::data());
            self::fail('The SIRET of another account should be refused.');
        } catch (SiretAlreadyUsed) {
        }

        self::assertSame(0, self::profileCount($userId));
        self::assertSame(1, self::profileCount($otherId));
    }

    /** The geocoder inserts a profile for the given account, as a request running at the same time would. */
    private static function editorWithConcurrentProfile(int $userId, string $siret): CollectorProfileEditor
    {
        return new CollectorProfileEditor(
            new ConcurrentProfileGeocoder(static::getContainer()->get(Connection::class), $userId, $siret),
            static::getContainer()->get(CollectorProfileRepository::class),
            self::entityManager(),
            static::getContainer()->get(ClockInterface::class),
        );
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
