<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collector;

use App\Geo\Geocoder;
use App\Geo\GeoPoint;
use Doctrine\DBAL\Connection;

/** Inserts a collector profile while the city is being geocoded. */
final readonly class ConcurrentProfileGeocoder implements Geocoder
{
    public function __construct(
        private Connection $connection,
        private int $userId,
        private string $siret,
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
            'siret' => $this->siret,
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
}
