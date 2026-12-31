<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\Collector;

use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Factory\CollectorProfileFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\CollectorTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * Resubmission of a rejected application and collector profile page (spec 007, US-4 and US-5).
 * Form `collector_application`; the existing profiles are in Lyon.
 */
final class CollectorResubmissionTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CollectorTestTrait;
    use Factories;

    private const string URL = '/collector/profile/resubmit';
    private const string OTHER_SIRET = '55208131766522';
    private const string REASON = 'Numéro SIRET introuvable';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    #[TestDox('F17: a rejected profile shows the reason and a link to correct the application')]
    public function testTheProfileShowsTheReasonAndTheLink(): void
    {
        $this->client->loginUser($this->rejectedUser());

        $crawler = $this->client->request('GET', '/collector/profile');

        self::assertSelectorTextContains('main', self::REASON);
        self::assertSame(self::URL, parse_url($crawler->selectLink('Corriger ma candidature')->link()->getUri(), \PHP_URL_PATH));
    }

    #[TestDox('F17: the resubmission form is prefilled except the charter')]
    public function testTheFormIsPrefilledExceptTheCharter(): void
    {
        $this->client->loginUser($this->rejectedUser());

        $crawler = $this->client->request('GET', self::URL);

        self::assertResponseIsSuccessful();
        $values = $crawler->filter('form[name="collector_application"]')->form()->getPhpValues()['collector_application'];
        self::assertIsArray($values);
        self::assertArrayNotHasKey('charterAccepted', $values);
        unset($values['_token']);
        self::assertEquals(['postalCode' => '69002', 'city' => 'Lyon', 'radiusKm' => '10', 'vehicleType' => 'car', 'siret' => self::SIRET], $values);
    }

    #[TestDox('F17: editing a rejected profile leads to the resubmission')]
    public function testTheEditionOfARejectedProfileRedirects(): void
    {
        $this->client->loginUser($this->rejectedUser());

        $this->client->request('GET', '/collector/profile/edit');

        self::assertResponseRedirects(self::URL);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function siretProvider(): iterable
    {
        yield 'own SIRET' => [self::SIRET];
        yield 'new SIRET' => [self::OTHER_SIRET];
    }

    #[DataProvider('siretProvider')]
    #[TestDox('F18: a resubmission makes a new pending, dated and located application, keeping the payment account')]
    public function testAResubmissionMakesANewApplication(string $siret): void
    {
        self::mockTime('2027-01-04 10:00:00');
        $user = $this->rejectedUser();
        $accountId = self::reloadProfile($user)->getPaymentAccountId();
        self::assertNotNull($accountId);
        $this->client->loginUser($user);

        $this->resubmit(['siret' => $siret]);

        self::assertResponseRedirects('/collector/profile', Response::HTTP_SEE_OTHER);
        $state = self::profileState($user);
        self::assertSame(
            ['pending', $siret, 'Paris', 48.8566, 2.3522, '2027-01-04 10:00:00', '2027-01-04 10:00:00'],
            [$state['status'], $state['siret'], $state['city'], $state['latitude'], $state['longitude'], $state['appliedAt'], $state['charterAcceptedAt']],
        );
        $profile = self::reloadProfile($user);
        self::assertSame([null, $accountId], [$profile->getRejectionReason(), $profile->getPaymentAccountId()]);
    }

    /**
     * A null value removes the field (unchecked box).
     *
     * @return iterable<string, array{array<string, mixed>, ?string, ?string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'SIRET of another account' => [['siret' => self::OTHER_SIRET], 'siret', null];
        yield 'charter not accepted' => [['charterAccepted' => null], 'charterAccepted', null];
        yield 'unknown city' => [['city' => 'Ville introuvable'], 'city', null];
        yield 'wrong CSRF token' => [[], null, 'invalid'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('refusedProvider')]
    #[TestDox('F19: a refused resubmission gives 422 on the field and leaves the profile intact')]
    public function testARefusedResubmissionLeavesTheProfileIntact(array $overrides, ?string $field, ?string $token): void
    {
        CollectorProfileFactory::createOne(['siret' => self::OTHER_SIRET]);
        $user = $this->rejectedUser();
        $before = self::profileState($user);
        $this->client->loginUser($user);

        $this->resubmit($overrides, $token);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        if (null !== $field) {
            self::assertSelectorExists(\sprintf('#collector_application_%s_error', $field));
        }
        self::assertSame($before, self::profileState($user));
        self::assertSame(self::REASON, self::reloadProfile($user)->getRejectionReason());
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function notRejectedProvider(): iterable
    {
        foreach (['GET', 'POST'] as $method) {
            yield $method.' with a pending profile' => [$method, 'pending', '/collector/profile'];
            yield $method.' with an approved profile' => [$method, 'approved', '/collector/profile'];
            yield $method.' without profile' => [$method, null, '/collector/apply'];
            yield $method.' as a visitor' => [$method, 'visitor', '/login'];
        }
    }

    #[DataProvider('notRejectedProvider')]
    #[TestDox('F20: resubmitting without a rejected profile redirects and changes no SIRET')]
    public function testOnlyARejectedProfileCanBeResubmitted(string $method, ?string $case, string $target): void
    {
        $user = UserFactory::createOne();
        if ('pending' === $case || 'approved' === $case) {
            self::profileInLyon($user, [], 'approved' === $case);
        }
        if ('visitor' !== $case) {
            $this->client->loginUser($user);
        }
        $parameters = 'POST' === $method ? ['collector_application' => self::applicationData(['siret' => self::OTHER_SIRET, '_token' => 'csrf-token'])] : [];

        $this->client->request($method, self::URL, $parameters);

        self::assertResponseRedirects($target);
        $profiles = self::entityManager()->getRepository(CollectorProfile::class)->findAll();
        self::assertSame(
            'pending' === $case || 'approved' === $case ? [self::SIRET] : [],
            array_map(static fn (CollectorProfile $profile): string => $profile->getSiret(), $profiles),
        );
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function readinessProvider(): iterable
    {
        yield 'account no longer ready' => [false];
        yield 'account ready' => [true];
    }

    #[DataProvider('readinessProvider')]
    #[TestDox('F22: an approved collector keeps status and role, with an alert only if the account is not ready')]
    public function testAnApprovedCollectorIsAlertedWhenTheAccountIsNotReady(bool $ready): void
    {
        $user = UserFactory::new()->collector()->create();
        self::profileInLyon($user, ['paymentAccountId' => 'acct_test_1', 'payoutsEnabled' => $ready], true);
        $this->client->loginUser($user);

        $this->client->request('GET', '/collector/profile');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount($ready ? 0 : 1, 'main [data-slot="alert"]');
        $profile = self::reloadProfile($user);
        self::assertSame('approved', $profile->getStatus()->value);
        self::assertContains('ROLE_COLLECTOR', $profile->getUser()->getRoles());
    }

    private function rejectedUser(): User
    {
        $user = UserFactory::createOne();
        CollectorProfileFactory::new()->readyForPayouts()->rejected(self::REASON)->create([
            'user' => $user, 'siret' => self::SIRET, 'postalCode' => '69002', 'city' => 'Lyon',
            'latitude' => '45.7640000', 'longitude' => '4.8357000', 'appliedAt' => new \DateTimeImmutable('2026-11-23 09:00:00'),
        ]);

        return $user;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function resubmit(array $overrides = [], ?string $token = null): void
    {
        $data = array_filter(self::applicationData($overrides), static fn (mixed $value): bool => null !== $value);
        self::submitForm($this->client, 'collector_application', self::URL, $data, $token);
    }
}
