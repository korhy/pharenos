<?php

declare(strict_types=1);

namespace App\Geo;

/**
 * A WGS84 position. Stored as DECIMAL(10,7) strings, converted at the boundary.
 */
final readonly class GeoPoint
{
    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {
        if ($latitude < -90.0 || $latitude > 90.0) {
            throw new \InvalidArgumentException(\sprintf('Latitude %F is outside [-90, 90].', $latitude));
        }
        if ($longitude < -180.0 || $longitude > 180.0) {
            throw new \InvalidArgumentException(\sprintf('Longitude %F is outside [-180, 180].', $longitude));
        }
    }

    /**
     * @return array{latitude: string, longitude: string} DECIMAL(10,7) strings, 7 decimals
     */
    public function toDecimalStrings(): array
    {
        return [
            'latitude' => number_format($this->latitude, 7, '.', ''),
            'longitude' => number_format($this->longitude, 7, '.', ''),
        ];
    }
}
