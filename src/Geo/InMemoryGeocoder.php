<?php

declare(strict_types=1);

namespace App\Geo;

use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;

/**
 * Test-environment geocoder (aliased in `when@test`): fixed coordinates, no network.
 * A street (or a city, for geocodeCity) containing « introuvable » is not found, one containing « indisponible » makes the service fail.
 */
final class InMemoryGeocoder implements Geocoder
{
    public function geocode(string $street, string $postalCode, string $city): GeoPoint
    {
        $this->failOn($street);

        return new GeoPoint(48.8698, 2.3317);
    }

    public function geocodeCity(string $postalCode, string $city): GeoPoint
    {
        $this->failOn($city);

        return new GeoPoint(48.8566, 2.3522);
    }

    private function failOn(string $input): void
    {
        if (str_contains($input, 'introuvable')) {
            throw new AddressNotFound('Address not found.');
        }
        if (str_contains($input, 'indisponible')) {
            throw new GeocodingUnavailable('Geocoder unavailable.');
        }
    }
}
