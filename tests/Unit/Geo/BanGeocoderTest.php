<?php

declare(strict_types=1);

namespace App\Tests\Unit\Geo;

use App\Geo\BanGeocoder;
use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TimeoutException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Acceptance rules of the Base Adresse Nationale answer (plan § Geocoding).
 */
final class BanGeocoderTest extends TestCase
{
    #[TestDox('U1: a housenumber result gives a GeoPoint read as [lon, lat], from a GET /search with q, postcode and limit=1')]
    public function testAHousenumberResultIsReadAsLonLatAndTheRequestIsWellFormed(): void
    {
        /** @var list<array{method: string, url: string, options: array<string, mixed>}> $requests */
        $requests = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return $this->featureResponse();
        }, 'https://geo.test');

        $point = (new BanGeocoder($client))->geocode('10 rue de la Paix', '75002', 'Paris');

        self::assertSame(48.8698, $point->latitude);
        self::assertSame(2.3317, $point->longitude);
        self::assertCount(1, $requests);
        self::assertSame('GET', $requests[0]['method']);
        self::assertSame('/search', parse_url($requests[0]['url'], \PHP_URL_PATH));
        $query = $this->queryOf($requests[0]['url'], $requests[0]['options']);
        self::assertSame('10 rue de la Paix Paris', $query['q'] ?? null);
        self::assertSame('75002', (string) ($query['postcode'] ?? null));
        self::assertSame('1', (string) ($query['limit'] ?? null));
    }

    #[TestDox('U2: a street result is accepted')]
    public function testAStreetResultIsAccepted(): void
    {
        $point = $this->geocoderAnswering($this->featureResponse(type: 'street'))->geocode('rue de la Paix', '75002', 'Paris');

        self::assertSame(48.8698, $point->latitude);
    }

    #[DataProvider('scoreProvider')]
    #[TestDox('U3: the score threshold is 0.6')]
    public function testTheScoreThreshold(float $score, bool $accepted): void
    {
        $geocoder = $this->geocoderAnswering($this->featureResponse(score: $score));

        if (!$accepted) {
            $this->expectException(AddressNotFound::class);
        }
        $point = $geocoder->geocode('10 rue de la Paix', '75002', 'Paris');

        self::assertSame(48.8698, $point->latitude);
    }

    /**
     * @return iterable<string, array{float, bool}>
     */
    public static function scoreProvider(): iterable
    {
        yield 'exactly 0.6' => [0.6, true];
        yield 'just below' => [0.59, false];
    }

    #[TestDox('U4: a postal code different from the typed one is refused')]
    public function testAPostalCodeMismatchIsRefused(): void
    {
        $geocoder = $this->geocoderAnswering($this->featureResponse(postcode: '75008'));

        $this->expectException(AddressNotFound::class);

        $geocoder->geocode('10 rue de la Paix', '75002', 'Paris');
    }

    #[DataProvider('tooVagueTypeProvider')]
    #[TestDox('U5: a municipality or a locality result is refused')]
    public function testAVagueResultTypeIsRefused(string $type): void
    {
        $geocoder = $this->geocoderAnswering($this->featureResponse(type: $type));

        $this->expectException(AddressNotFound::class);

        $geocoder->geocode('10 rue de la Paix', '75002', 'Paris');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tooVagueTypeProvider(): iterable
    {
        yield 'municipality' => ['municipality'];
        yield 'locality' => ['locality'];
    }

    #[TestDox('U6: an empty feature list is refused')]
    public function testNoFeatureIsRefused(): void
    {
        $geocoder = $this->geocoderAnswering(new MockResponse(json_encode(['type' => 'FeatureCollection', 'features' => []], \JSON_THROW_ON_ERROR)));

        $this->expectException(AddressNotFound::class);

        $geocoder->geocode('10 rue de la Paix', '75002', 'Paris');
    }

    #[TestDox('U7: a transport error makes the service unavailable')]
    public function testATransportErrorMeansUnavailable(): void
    {
        $geocoder = $this->geocoderAnswering(new MockResponse('', ['error' => 'Connection refused']));

        $this->expectException(GeocodingUnavailable::class);

        $geocoder->geocode('10 rue de la Paix', '75002', 'Paris');
    }

    #[TestDox('U8: a timeout makes the service unavailable')]
    public function testATimeoutMeansUnavailable(): void
    {
        $body = (static function () {
            yield new TimeoutException('Idle timeout reached for "https://geo.test/search".');
        })();
        $geocoder = $this->geocoderAnswering(new MockResponse($body));

        $this->expectException(GeocodingUnavailable::class);

        $geocoder->geocode('10 rue de la Paix', '75002', 'Paris');
    }

    #[DataProvider('failingStatusProvider')]
    #[TestDox('U9: a non-2xx status makes the service unavailable')]
    public function testANon2xxStatusMeansUnavailable(int $status): void
    {
        $geocoder = $this->geocoderAnswering(new MockResponse('{}', ['http_code' => $status]));

        $this->expectException(GeocodingUnavailable::class);

        $geocoder->geocode('10 rue de la Paix', '75002', 'Paris');
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function failingStatusProvider(): iterable
    {
        yield '500' => [500];
        yield '503' => [503];
        yield '400' => [400];
    }

    #[TestDox('004 U1: a municipality is searched with q, postcode, type, autocomplete=0 and limit=1, and read as [lon, lat]')]
    public function testACityIsSearchedAsAMunicipalityAndReadAsLonLat(): void
    {
        /** @var list<array{method: string, url: string, options: array<string, mixed>}> $requests */
        $requests = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return $this->featureResponse(type: 'municipality');
        }, 'https://geo.test');

        $point = (new BanGeocoder($client))->geocodeCity('75002', 'Paris');

        self::assertSame(48.8698, $point->latitude);
        self::assertSame(2.3317, $point->longitude);
        self::assertCount(1, $requests);
        self::assertSame('GET', $requests[0]['method']);
        self::assertSame('/search', parse_url($requests[0]['url'], \PHP_URL_PATH));
        $query = $this->queryOf($requests[0]['url'], $requests[0]['options']);
        self::assertSame('75002 Paris', $query['q'] ?? null);
        self::assertSame('75002', (string) ($query['postcode'] ?? null));
        self::assertSame('municipality', $query['type'] ?? null);
        self::assertSame('0', (string) ($query['autocomplete'] ?? null));
        self::assertSame('1', (string) ($query['limit'] ?? null));
    }

    #[TestDox('004 U2: a municipality whose postal code differs from the typed one is accepted')]
    public function testACityWithAnotherPostalCodeIsAccepted(): void
    {
        $geocoder = $this->geocoderAnswering($this->featureResponse(postcode: '75008', type: 'municipality'));

        $point = $geocoder->geocodeCity('75002', 'Paris');

        self::assertSame(48.8698, $point->latitude);
    }

    #[DataProvider('scoreProvider')]
    #[TestDox('004 U3: the score threshold of a municipality is 0.6')]
    public function testTheCityScoreThreshold(float $score, bool $accepted): void
    {
        $geocoder = $this->geocoderAnswering($this->featureResponse(score: $score, type: 'municipality'));

        if (!$accepted) {
            $this->expectException(AddressNotFound::class);
        }
        $point = $geocoder->geocodeCity('75002', 'Paris');

        self::assertSame(48.8698, $point->latitude);
    }

    #[DataProvider('notAMunicipalityProvider')]
    #[TestDox('004 U4: a street, a locality or no result at all is not a municipality')]
    public function testAResultThatIsNotAMunicipalityIsRefused(?string $type): void
    {
        $response = null === $type
            ? new MockResponse(json_encode(['type' => 'FeatureCollection', 'features' => []], \JSON_THROW_ON_ERROR))
            : $this->featureResponse(type: $type);
        $geocoder = $this->geocoderAnswering($response);

        $this->expectException(AddressNotFound::class);

        $geocoder->geocodeCity('75002', 'Paris');
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function notAMunicipalityProvider(): iterable
    {
        yield 'street' => ['street'];
        yield 'locality' => ['locality'];
        yield 'empty list' => [null];
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unavailableCitySearchProvider(): iterable
    {
        yield 'transport error' => [['error' => 'Connection refused']];
        yield '503' => [['http_code' => 503]];
    }

    /**
     * @param array<string, mixed> $info
     */
    #[DataProvider('unavailableCitySearchProvider')]
    #[TestDox('004 U5: a transport error or a 503 on a city search makes the service unavailable')]
    public function testACitySearchThatFailsMeansUnavailable(array $info): void
    {
        $geocoder = $this->geocoderAnswering(new MockResponse('{}', $info));

        $this->expectException(GeocodingUnavailable::class);

        $geocoder->geocodeCity('75002', 'Paris');
    }

    private function geocoderAnswering(MockResponse $response): BanGeocoder
    {
        return new BanGeocoder(new MockHttpClient($response, 'https://geo.test'));
    }

    private function featureResponse(float $score = 0.9, string $postcode = '75002', string $type = 'housenumber'): MockResponse
    {
        return new MockResponse(json_encode([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature',
                'geometry' => ['type' => 'Point', 'coordinates' => [2.3317, 48.8698]],
                'properties' => ['score' => $score, 'postcode' => $postcode, 'type' => $type, 'city' => 'Paris'],
            ]],
        ], \JSON_THROW_ON_ERROR), ['response_headers' => ['content-type' => 'application/json']]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function queryOf(string $url, array $options): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $fromUrl);
        $fromOptions = \is_array($options['query'] ?? null) ? $options['query'] : [];

        return array_merge($fromUrl, $fromOptions);
    }
}
