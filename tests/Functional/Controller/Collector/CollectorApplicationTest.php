<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\Collector;

use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Factory\CollectorProfileFactory;
use App\Factory\UserFactory;
use App\Geo\Geocoder;
use App\Tests\Functional\Collector\ConcurrentProfileGeocoder;
use App\Tests\Functional\CollectorTestTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * « Devenir collecteur » (spec 004, US-1 and US-3). Form `collector_application`. The geocoder is
 * the in-memory one (48.8566 / 2.3522 for a city).
 */
final class CollectorApplicationTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CollectorTestTrait;
    use Factories;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    /**
     * @return iterable<string, array{string, string, ?string}>
     */
    public static function protectedPageProvider(): iterable
    {
        yield 'open the application' => ['GET', '/collector/apply', null];
        yield 'send the application' => ['POST', '/collector/apply', 'collector_application'];
        yield 'open the profile' => ['GET', '/collector/profile', null];
        yield 'open the profile edition' => ['GET', '/collector/profile/edit', null];
        yield 'send the profile edition' => ['POST', '/collector/profile/edit', 'collector_settings'];
    }

    #[DataProvider('protectedPageProvider')]
    #[TestDox('F1: an anonymous visitor is sent to the login page and creates no profile')]
    public function testAnAnonymousVisitorIsSentToLogin(string $method, string $url, ?string $formName): void
    {
        $parameters = null === $formName ? [] : [$formName => self::applicationData(['_token' => 'csrf-token'])];

        $this->client->request($method, $url, $parameters);

        self::assertResponseRedirects('/login');
        self::assertSame(0, self::countRows(CollectorProfile::class));
    }

    #[TestDox('F2: an unverified account is asked to verify its email and gets no application form')]
    public function testAnUnverifiedAccountIsAskedToVerifyItsEmail(): void
    {
        $this->client->loginUser(UserFactory::new()->unverified()->create());

        $this->client->request('GET', '/collector/apply');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="/verify/email/resend"]');
        self::assertSelectorNotExists('form[name="collector_application"]');
    }

    #[TestDox('F2: an unverified account cannot send an application')]
    public function testAnUnverifiedAccountCannotApply(): void
    {
        $this->client->loginUser(UserFactory::new()->unverified()->create());

        $this->client->request('POST', '/collector/apply', ['collector_application' => self::applicationData(['_token' => 'csrf-token'])]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame(0, self::countRows(CollectorProfile::class));
    }

    #[TestDox('F3: a valid application creates a pending, located and dated profile without the collector role')]
    public function testAValidApplicationCreatesAPendingProfile(): void
    {
        self::mockTime('2027-01-04 10:00:00');
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $this->apply();

        self::assertResponseRedirects('/collector/profile', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorExists('[role="status"]');
        self::assertSame([
            'status' => 'pending',
            'siret' => self::SIRET,
            'vehicleType' => 'car',
            'radiusKm' => 10,
            'postalCode' => '75002',
            'city' => 'Paris',
            'latitude' => 48.8566,
            'longitude' => 2.3522,
            'appliedAt' => '2027-01-04 10:00:00',
            'charterAcceptedAt' => '2027-01-04 10:00:00',
        ], self::profileState($user));
        self::assertNotContains('ROLE_COLLECTOR', self::reloadProfile($user)->getUser()->getRoles());
    }

    /**
     * A null value removes the field from the submission (unchecked box).
     *
     * @return iterable<string, array{string, ?string}>
     */
    public static function invalidFieldProvider(): iterable
    {
        yield 'empty postal code' => ['postalCode', ''];
        yield 'postal code too short' => ['postalCode', '7500'];
        yield 'postal code with letters' => ['postalCode', 'ABCDE'];
        yield 'empty city' => ['city', ''];
        yield 'city of 121 characters' => ['city', str_repeat('a', 121)];
        yield 'empty radius' => ['radiusKm', ''];
        yield 'radius of 15 km' => ['radiusKm', '15'];
        yield 'empty vehicle' => ['vehicleType', ''];
        yield 'empty SIRET' => ['siret', ''];
        yield 'SIRET of 13 digits' => ['siret', '7328293200007'];
        yield 'SIRET with a letter' => ['siret', '7328293200007A'];
        yield 'SIRET with a wrong key' => ['siret', '73282932000075'];
        yield 'charter not accepted' => ['charterAccepted', null];
    }

    #[DataProvider('invalidFieldProvider')]
    #[TestDox('F4: a missing or out-of-bounds field gives 422 with the error on the field and no profile')]
    public function testAnInvalidFieldIsRefused(string $field, ?string $value): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $data = self::applicationData([$field => $value]);
        if (null === $value) {
            unset($data[$field]);
        }

        self::submitForm($this->client, 'collector_application', '/collector/apply', $data);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists(\sprintf('#collector_application_%s_error', $field));
        self::assertSame(0, self::countRows(CollectorProfile::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function validBoundaryProvider(): iterable
    {
        yield 'city of 120 characters' => [['city' => str_repeat('a', 120)]];
        yield 'radius of 5 km' => [['radiusKm' => '5']];
        yield 'radius of 50 km' => [['radiusKm' => '50']];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('validBoundaryProvider')]
    #[TestDox('F5: the bounds (120 characters, 5 and 50 km) are accepted')]
    public function testTheFieldBoundsAreAccepted(array $overrides): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->apply($overrides);

        self::assertResponseRedirects('/collector/profile', Response::HTTP_SEE_OTHER);
    }

    #[TestDox('F6: a SIRET typed with spaces is stored without them')]
    public function testASiretWithSpacesIsStoredWithoutThem(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $this->apply(['siret' => '732 829 320 00074']);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(self::SIRET, self::reloadProfile($user)->getSiret());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unusableCityProvider(): iterable
    {
        yield 'unknown city' => ['Ville introuvable', 'non reconnue'];
        yield 'geocoder unavailable' => ['Ville indisponible', 'plus tard'];
    }

    #[DataProvider('unusableCityProvider')]
    #[TestDox('F7: an unknown city or an unavailable geocoder gives 422, its own message on the city and no profile')]
    public function testAnUnusableCityIsRefused(string $city, string $message): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->apply(['city' => $city]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#collector_application_city_error', $message);
        self::assertSame(0, self::countRows(CollectorProfile::class));
    }

    #[TestDox('F8: an invalid CSRF token is refused and creates no profile')]
    public function testAnInvalidCsrfTokenIsRefused(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        self::submitForm($this->client, 'collector_application', '/collector/apply', self::applicationData(), 'invalid');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(0, self::countRows(CollectorProfile::class));
    }

    #[TestDox('F9: an account that already has a profile is sent to it when opening the application')]
    public function testOpeningTheApplicationWithAProfileRedirectsToIt(): void
    {
        $user = $this->userWithProfile();

        $this->client->loginUser($user);
        $this->client->request('GET', '/collector/apply');

        self::assertResponseRedirects('/collector/profile');
    }

    #[TestDox('F9: sending a second application redirects to the profile and leaves the only profile unchanged')]
    public function testASecondApplicationChangesNothing(): void
    {
        $user = $this->userWithProfile();
        $before = self::profileState($user);
        $this->client->loginUser($user);

        $this->client->request('POST', '/collector/apply', ['collector_application' => self::applicationData(['_token' => 'csrf-token'])]);

        self::assertResponseRedirects('/collector/profile', Response::HTTP_SEE_OTHER);
        self::assertSame(1, self::countRows(CollectorProfile::class));
        self::assertSame($before, self::profileState($user));
    }

    #[TestDox('F11: a SIRET already declared by another account is refused on its field')]
    public function testASiretDeclaredByAnotherAccountIsRefused(): void
    {
        CollectorProfileFactory::createOne(['siret' => self::SIRET]);
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $this->apply(['siret' => '732 829 320 00074']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#collector_application_siret_error', 'déjà utilisé');
        self::assertSame(1, self::countRows(CollectorProfile::class));
    }

    #[TestDox('F11: a SIRET taken by another account during the submission shows the same error')]
    public function testASiretTakenDuringTheSubmissionIsRefused(): void
    {
        $other = UserFactory::createOne();
        $this->client->loginUser(UserFactory::createOne());
        $this->client->disableReboot();
        $container = static::getContainer();
        $container->set(Geocoder::class, new ConcurrentProfileGeocoder($container->get(Connection::class), (int) $other->getId(), self::SIRET));

        $this->apply();

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#collector_application_siret_error', 'déjà utilisé');
    }

    #[TestDox('F21: the charter is public, states the collector’s commitments and recalls the demonstration')]
    public function testTheCharterIsPublic(): void
    {
        $this->client->request('GET', '/collector-charter');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Charte du collecteur');
        self::assertSelectorTextContains('main', 'Pharenos est une démonstration.');
        self::assertSelectorTextContains('main', 'Vous déposez tous les appareils dans les 7 jours');
        self::assertSelectorTextNotContains('main', 'Texte à venir');
        self::assertSelectorExists('main a[href="/terms"]');
    }

    #[TestDox('F21: the application form links to the charter')]
    public function testTheApplicationFormLinksToTheCharter(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/collector/apply');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[name="collector_application"] a[href="/collector-charter"]');
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function apply(array $overrides = []): void
    {
        self::submitForm($this->client, 'collector_application', '/collector/apply', self::applicationData($overrides));
    }

    private function userWithProfile(): User
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user);

        return $user;
    }
}
