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
    private const array ACCEPTED_TYPES = ['housenumber', 'street'];

    public function __construct(
        #[Autowire(service: 'geocoder.client')]
        private HttpClientInterface $client,
    ) {
    }

    public function geocode(string $street, string $postalCode, string $city): GeoPoint
    {
        try {
            $response = $this->client->request('GET', 'search', [
                'query' => ['q' => $street.' '.$city, 'postcode' => $postalCode, 'limit' => 1],
            ]);
            $data = $response->toArray();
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
        $coordinates = \is_array($geometry['coordinates'] ?? null) ? $geometry['coordinates'] : [];

        $score = $properties['score'] ?? null;
        $longitude = $coordinates[0] ?? null;
        $latitude = $coordinates[1] ?? null;
        if (!is_numeric($score) || (float) $score < self::MIN_SCORE
            || (string) ($properties['postcode'] ?? '') !== $postalCode
            || !\in_array($properties['type'] ?? null, self::ACCEPTED_TYPES, true)
            || !is_numeric($longitude) || !is_numeric($latitude)
        ) {
            throw new AddressNotFound('No reliable result for this address.');
        }

        try {
            // GeoJSON order: [longitude, latitude].
            return new GeoPoint((float) $latitude, (float) $longitude);
        } catch (\InvalidArgumentException $exception) {
            throw new AddressNotFound('The result has invalid coordinates.', 0, $exception);
        }
    }
}
