<?php

declare(strict_types=1);

namespace App\Geo;

use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;

/**
 * Test-environment geocoder (aliased in `when@test`): fixed coordinates, no network.
 * A street containing « introuvable » is not found, one containing « indisponible » makes the service fail.
 */
final class InMemoryGeocoder implements Geocoder
{
    public function geocode(string $street, string $postalCode, string $city): GeoPoint
    {
        if (str_contains($street, 'introuvable')) {
            throw new AddressNotFound('Address not found.');
        }
        if (str_contains($street, 'indisponible')) {
            throw new GeocodingUnavailable('Geocoder unavailable.');
        }

        return new GeoPoint(48.8698, 2.3317);
    }
}
