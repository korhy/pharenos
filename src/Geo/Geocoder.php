<?php

declare(strict_types=1);

namespace App\Geo;

use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;

interface Geocoder
{
    /**
     * @throws AddressNotFound      when no reliable match exists for the address
     * @throws GeocodingUnavailable when the service cannot answer (transport error, timeout, non-2xx)
     */
    public function geocode(string $street, string $postalCode, string $city): GeoPoint;

    /**
     * The centre of a city, without any street.
     *
     * @throws AddressNotFound      when no reliable match exists for the city
     * @throws GeocodingUnavailable when the service cannot answer (transport error, timeout, non-2xx)
     */
    public function geocodeCity(string $postalCode, string $city): GeoPoint;
}
