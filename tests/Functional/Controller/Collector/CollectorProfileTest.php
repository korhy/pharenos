<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\Collector;

use App\Enum\VehicleType;
use App\Factory\UserFactory;
use App\Tests\Functional\CollectorTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * « Mon profil collecteur » and its edition (spec 004, US-2). Form `collector_settings`. The
 * existing profiles are in Lyon, the in-memory geocoder answers 48.8566 / 2.3522.
 */
final class CollectorProfileTest extends WebTestCase
{
    use CollectorTestTrait;
    use Factories;

    /** Valid Luhn key. */
    private const string OTHER_SIRET = '55208131766522';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    #[TestDox('F12: the owner sees the status, city, postal code, radius, vehicle, SIRET and application date')]
    public function testTheOwnerSeesTheirProfile(): void
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user, ['radiusKm' => 20, 'vehicleType' => VehicleType::Van]);
        $this->client->loginUser($user);

        $this->client->request('GET', '/collector/profile');

        self::assertResponseIsSuccessful();
        foreach (['En attente', 'Lyon', '69002', '20 km', 'Utilitaire', '23/11/2026'] as $expected) {
            self::assertSelectorTextContains('main', $expected);
        }
        // Spaces are ignored: the SIRET may be shown in groups.
        self::assertStringContainsString(self::SIRET, (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $this->client->getCrawler()->filter('main')->text()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function profilePageProvider(): iterable
    {
        yield 'profile' => ['/collector/profile'];
        yield 'edition' => ['/collector/profile/edit'];
    }

    #[DataProvider('profilePageProvider')]
    #[TestDox('F13: an account without profile is sent to the application')]
    public function testAnAccountWithoutProfileIsSentToTheApplication(string $url): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', $url);

        self::assertResponseRedirects('/collector/apply');
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function statusProvider(): iterable
    {
        yield 'pending' => [false];
        yield 'approved' => [true];
    }

    #[DataProvider('statusProvider')]
    #[TestDox('F14: a valid edition replaces the values and the position, not the status, the SIRET or the dates')]
    public function testAValidEditionReplacesTheSettings(bool $approved): void
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user, [], $approved);
        $before = self::profileState($user);
        $this->client->loginUser($user);

        $this->edit();

        self::assertResponseRedirects('/collector/profile', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorExists('[role="status"]');
        self::assertSame(array_replace($before, [
            'vehicleType' => 'van',
            'radiusKm' => 20,
            'postalCode' => '75002',
            'city' => 'Paris',
            'latitude' => 48.8566,
            'longitude' => 2.3522,
        ]), self::profileState($user));
    }

    #[TestDox('F15: a new postal code alone recomputes the position')]
    public function testANewPostalCodeRecomputesThePosition(): void
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user);
        $this->client->loginUser($user);

        $this->edit(['postalCode' => '69003', 'city' => 'Lyon']);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        $state = self::profileState($user);
        self::assertSame([48.8566, 2.3522], [$state['latitude'], $state['longitude']]);
    }

    #[TestDox('F16: changing only the radius and the vehicle succeeds without geocoding')]
    public function testAnEditionOfTheSameCityDoesNotGeocode(): void
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user, ['city' => 'Ville indisponible']);
        $before = self::profileState($user);
        $this->client->loginUser($user);

        $this->edit(['postalCode' => '69002', 'city' => 'Ville indisponible']);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(array_replace($before, ['vehicleType' => 'van', 'radiusKm' => 20]), self::profileState($user));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedEditionProvider(): iterable
    {
        yield 'empty city' => [['city' => ''], 'city'];
        yield 'radius of 15 km' => [['radiusKm' => '15'], 'radiusKm'];
        yield 'unknown city' => [['city' => 'Ville introuvable'], 'city'];
        yield 'geocoder unavailable' => [['city' => 'Ville indisponible'], 'city'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('refusedEditionProvider')]
    #[TestDox('F17: a refused edition gives 422 with the error on the field and leaves the profile intact')]
    public function testARefusedEditionLeavesTheProfileIntact(array $overrides, string $field): void
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user);
        $before = self::profileState($user);
        $this->client->loginUser($user);

        $this->edit($overrides);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists(\sprintf('#collector_settings_%s_error', $field));
        self::assertSame($before, self::profileState($user));
    }

    #[TestDox('F18: the edition form has no SIRET field')]
    public function testTheEditionFormHasNoSiretField(): void
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user);
        $this->client->loginUser($user);

        $this->client->request('GET', '/collector/profile/edit');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name="collector_settings[siret]"]');
    }

    #[TestDox('F18: a SIRET and a status added to the submission have no effect')]
    public function testAddedSiretAndStatusHaveNoEffect(): void
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user);
        $this->client->loginUser($user);

        $this->edit(['siret' => self::OTHER_SIRET, 'status' => 'approved']);

        // Either refused (extra fields) or accepted: only the absence of effect is specified.
        self::assertContains($this->client->getResponse()->getStatusCode(), [Response::HTTP_SEE_OTHER, Response::HTTP_UNPROCESSABLE_ENTITY]);
        $state = self::profileState($user);
        self::assertSame([self::SIRET, 'pending'], [$state['siret'], $state['status']]);
    }

    #[TestDox('F19: an invalid CSRF token is refused and leaves the profile intact')]
    public function testAnInvalidCsrfTokenIsRefused(): void
    {
        $user = UserFactory::createOne();
        self::profileInLyon($user);
        $before = self::profileState($user);
        $this->client->loginUser($user);

        self::submitForm($this->client, 'collector_settings', '/collector/profile/edit', self::settingsData(), 'invalid');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame($before, self::profileState($user));
    }

    #[TestDox('F20: a collector only sees their own profile')]
    public function testAUserNeverSeesAnotherProfile(): void
    {
        $owner = UserFactory::createOne();
        self::profileInLyon($owner);
        $other = UserFactory::createOne();
        self::profileInLyon($other, ['siret' => self::OTHER_SIRET, 'postalCode' => '44000', 'city' => 'Nantes']);
        $this->client->loginUser($other);

        $this->client->request('GET', '/collector/profile');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Nantes');
        self::assertSelectorTextNotContains('main', 'Lyon');
        self::assertStringNotContainsString(self::SIRET, (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $this->client->getCrawler()->filter('main')->text()));
    }

    #[TestDox('F20: editing a profile leaves the profile of another account intact')]
    public function testAnEditionLeavesTheOtherProfilesIntact(): void
    {
        $owner = UserFactory::createOne();
        self::profileInLyon($owner);
        $other = UserFactory::createOne();
        self::profileInLyon($other, ['siret' => self::OTHER_SIRET]);
        $before = self::profileState($owner);
        $this->client->loginUser($other);

        $this->edit();

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame($before, self::profileState($owner));
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function menuProvider(): iterable
    {
        yield 'without profile' => [false, '/collector/apply'];
        yield 'with a profile' => [true, '/collector/profile'];
    }

    #[DataProvider('menuProvider')]
    #[TestDox('F22: « Espace collecteur » is hidden to visitors and leads to the profile or else to the application')]
    public function testTheMenuLeadsToTheCollectorSpace(bool $hasProfile, string $expectedPath): void
    {
        $user = UserFactory::createOne();
        if ($hasProfile) {
            self::profileInLyon($user);
        }
        self::assertCount(0, $this->client->request('GET', '/')->selectLink('Espace collecteur'));
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/');
        self::assertCount(1, $crawler->selectLink('Espace collecteur'));

        $this->client->click($crawler->selectLink('Espace collecteur')->link());
        while ($this->client->getResponse()->isRedirect()) {
            $this->client->followRedirect();
        }

        self::assertResponseIsSuccessful();
        self::assertSame($expectedPath, $this->client->getRequest()->getPathInfo());
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function edit(array $overrides = []): void
    {
        self::submitForm($this->client, 'collector_settings', '/collector/profile/edit', self::settingsData($overrides));
    }
}
