<?php

declare(strict_types=1);

namespace App\Geo;

use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Geocoding through the Base Adresse Nationale (IGN Géoplateforme), see ADR 0006.
 */
final readonly class BanGeocoder implements Geocoder
{
    private const float MIN_SCORE = 0.6;
    private const array STREET_TYPES = ['housenumber', 'street'];
    private const string CITY_TYPE = 'municipality';

    public function __construct(
        #[Autowire(service: 'geocoder.client')]
        private HttpClientInterface $client,
    ) {
    }

    public function geocode(string $street, string $postalCode, string $city): GeoPoint
    {
        $feature = $this->bestMatch(['q' => $street.' '.$city, 'postcode' => $postalCode, 'limit' => 1], self::STREET_TYPES);
        if ((string) ($feature['properties']['postcode'] ?? '') !== $postalCode) {
            throw new AddressNotFound('No reliable result for this address.');
        }

        return $this->toGeoPoint($feature['coordinates']);
    }

    /**
     * The postal code filters the search but the one of the result is not compared: a city may have several.
     * It is also in `q`, which the API refuses under 3 characters (Eu, Us, Y).
     */
    public function geocodeCity(string $postalCode, string $city): GeoPoint
    {
        $feature = $this->bestMatch([
            'q' => $postalCode.' '.$city,
            'postcode' => $postalCode,
            'type' => self::CITY_TYPE,
            'autocomplete' => 0,
            'limit' => 1,
        ], [self::CITY_TYPE]);

        return $this->toGeoPoint($feature['coordinates']);
    }

    /**
     * @param array<string, string|int> $query
     * @param list<string>              $acceptedTypes
     *
     * @return array{properties: array<mixed>, coordinates: array<mixed>}
     */
    private function bestMatch(array $query, array $acceptedTypes): array
    {
        try {
            $data = $this->client->request('GET', 'search', ['query' => $query])->toArray();
        } catch (ExceptionInterface $exception) {
            throw new GeocodingUnavailable('The geocoding service is unavailable.', 0, $exception);
        }

        $features = $data['features'] ?? null;
        $feature = \is_array($features) ? ($features[0] ?? null) : null;
        if (!\is_array($feature)) {
            throw new AddressNotFound('No result for this address.');
        }

        $properties = \is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
        $geometry = \is_array($feature['geometry'] ?? null) ? $feature['geometry'] : [];
        $score = $properties['score'] ?? null;
        if (!is_numeric($score) || (float) $score < self::MIN_SCORE || !\in_array($properties['type'] ?? null, $acceptedTypes, true)) {
            throw new AddressNotFound('No reliable result for this address.');
        }

        return ['properties' => $properties, 'coordinates' => \is_array($geometry['coordinates'] ?? null) ? $geometry['coordinates'] : []];
    }

    /**
     * @param array<mixed> $coordinates GeoJSON order: [longitude, latitude]
     */
    private function toGeoPoint(array $coordinates): GeoPoint
    {
        $longitude = $coordinates[0] ?? null;
        $latitude = $coordinates[1] ?? null;
        if (!is_numeric($longitude) || !is_numeric($latitude)) {
            throw new AddressNotFound('No reliable result for this address.');
        }

        try {
            return new GeoPoint((float) $latitude, (float) $longitude);
        } catch (\InvalidArgumentException $exception) {
            throw new AddressNotFound('The result has invalid coordinates.', 0, $exception);
        }
    }
}
