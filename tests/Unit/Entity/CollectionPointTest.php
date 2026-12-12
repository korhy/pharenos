<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\CollectionPoint;
use App\Geo\GeoPoint;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class CollectionPointTest extends TestCase
{
    #[TestDox('U13: locate() then getGeoPoint() give back the same coordinates')]
    public function testLocateThenGetGeoPointRoundTrips(): void
    {
        $point = new CollectionPoint();

        $point->locate(new GeoPoint(45.7640123, 4.8357456));

        self::assertEquals(new GeoPoint(45.7640123, 4.8357456), $point->getGeoPoint());
    }
}
