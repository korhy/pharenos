<?php

declare(strict_types=1);

namespace App\Tests\Unit\Geo;

use App\Geo\GeoPoint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class GeoPointTest extends TestCase
{
    #[TestDox('U10: the latitude and longitude bounds are accepted')]
    public function testTheBoundsAreAccepted(): void
    {
        $min = new GeoPoint(-90.0, -180.0);
        $max = new GeoPoint(90.0, 180.0);

        self::assertSame(-90.0, $min->latitude);
        self::assertSame(180.0, $max->longitude);
    }

    #[DataProvider('outOfRangeProvider')]
    #[TestDox('U10: a value just beyond the bounds is refused')]
    public function testAValueBeyondTheBoundsIsRefused(float $latitude, float $longitude): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GeoPoint($latitude, $longitude);
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function outOfRangeProvider(): iterable
    {
        yield 'latitude above' => [90.0001, 0.0];
        yield 'latitude below' => [-90.0001, 0.0];
        yield 'longitude above' => [0.0, 180.0001];
        yield 'longitude below' => [0.0, -180.0001];
    }

    #[TestDox('U11: the decimal strings have 7 decimals, rounded')]
    public function testTheDecimalStringsHaveSevenDecimals(): void
    {
        $strings = (new GeoPoint(48.123456789, 2.5))->toDecimalStrings();

        self::assertSame(['48.1234568', '2.5000000'], array_values($strings));
    }
}
