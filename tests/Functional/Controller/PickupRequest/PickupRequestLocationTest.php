<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\PickupRequest;

use App\Factory\AvailabilitySlotFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * Step 2: address, access, phone, comment and slots (US-1, FR-3, FR-4, FR-5).
 * Form `pickup_location`: street, postalCode, city, accessInfo, contactPhone, comment and a
 * collection `slots` of rows {date, startTime, endTime}. The geocoder is the in-memory one
 * (48.8698 / 2.3317).
 */
final class PickupRequestLocationTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PickupRequestTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        $this->client = self::createClient();
    }

    #[TestDox('F14: a new step 2 replaces the previous slots instead of adding to them')]
    public function testTheSlotsAreReplaced(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        AvailabilitySlotFactory::createOne([
            'pickupRequest' => $draft,
            'startAt' => new \DateTimeImmutable('2027-01-11 09:00', new \DateTimeZone('Europe/Paris')),
            'endAt' => new \DateTimeImmutable('2027-01-11 10:00', new \DateTimeZone('Europe/Paris')),
            'isSelected' => false,
        ]);
        $this->client->loginUser($user);
        self::assertCount(3, self::draftState($draft->getId())['slots']);

        self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData([
            'slots' => [['date' => '2027-01-12', 'startTime' => '08:00', 'endTime' => '09:00']],
        ]));

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(['2027-01-12 08:00/2027-01-12 09:00'], self::draftState($draft->getId())['slots']);
    }

    #[TestDox('F15: a valid step 2 stores the geocoded address, the access, the phone, the comment and the slots')]
    public function testAValidStepTwoStoresTheLocation(): void
    {
        ['laptop' => $laptop] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::stepOneDraft($user, $laptop);
        $this->client->loginUser($user);

        self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData());

        self::assertResponseRedirects(\sprintf('/requests/%d/summary', $draft->getId()), Response::HTTP_SEE_OTHER);
        $reloaded = self::reloadRequest($draft->getId());
        self::assertSame('10 rue de la Paix', $reloaded->getStreet());
        self::assertSame('75002', $reloaded->getPostalCode());
        self::assertSame('Paris', $reloaded->getCity());
        self::assertEqualsWithDelta(48.8698, (float) $reloaded->getLatitude(), 0.00001);
        self::assertEqualsWithDelta(2.3317, (float) $reloaded->getLongitude(), 0.00001);
        self::assertSame('Code 1234, 3e étage', $reloaded->getAccessInfo());
        self::assertSame('0612345678', $reloaded->getContactPhone());
        self::assertSame('Merci de sonner deux fois', $reloaded->getComment());
        self::assertSame('draft', $reloaded->getStatus()->value);
        $slots = $reloaded->getAvailabilitySlots()->toArray();
        self::assertCount(2, $slots);
        $starts = array_map(static fn ($slot): string => $slot->getStartAt()->format('Y-m-d H:i').'/'.$slot->getEndAt()->format('Y-m-d H:i'), $slots);
        sort($starts);
        self::assertSame(['2027-01-10 09:00/2027-01-10 12:00', '2027-01-10 14:00/2027-01-10 18:00'], $starts);
        foreach ($slots as $slot) {
            self::assertFalse($slot->isSelected());
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function unusableAddressProvider(): iterable
    {
        yield 'unknown address' => ['1 rue introuvable', '#pickup_location_street_error', 'reconnue'];
        yield 'geocoder unavailable' => ['1 rue indisponible', '#pickup_location_street_error', 'plus tard'];
    }

    #[DataProvider('unusableAddressProvider')]
    #[TestDox('F16/F17: an unknown address or an unavailable geocoder gives 422 and keeps the located draft as it was')]
    public function testAnUnusableAddressKeepsTheDraft(string $street, string $errorSelector, string $message): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $before = self::draftState($draft->getId());

        self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData(['street' => $street]));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains($errorSelector, $message);
        self::assertSame($before, self::draftState($draft->getId()));
    }

    #[TestDox('F16: an unknown address on a draft without address leaves it without address nor slot')]
    public function testAnUnknownAddressOnAFreshDraftLeavesItEmpty(): void
    {
        ['laptop' => $laptop] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::stepOneDraft($user, $laptop);
        $this->client->loginUser($user);

        self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData(['street' => '1 rue introuvable']));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $state = self::draftState($draft->getId());
        self::assertNull($state['street']);
        self::assertNull($state['latitude']);
        self::assertSame([], $state['slots']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidFieldProvider(): iterable
    {
        yield 'postal code too short' => [['postalCode' => '7500'], '#pickup_location_postalCode_error'];
        yield 'postal code with letters' => [['postalCode' => 'ABCDE'], '#pickup_location_postalCode_error'];
        yield 'empty street' => [['street' => ''], '#pickup_location_street_error'];
        yield 'empty city' => [['city' => ''], '#pickup_location_city_error'];
        yield 'access info of 256 characters' => [['accessInfo' => str_repeat('a', 256)], '#pickup_location_accessInfo_error'];
        yield 'comment of 1001 characters' => [['comment' => str_repeat('a', 1001)], '#pickup_location_comment_error'];
        yield 'phone 12345' => [['contactPhone' => '12345'], '#pickup_location_contactPhone_error'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidFieldProvider')]
    #[TestDox('F18: an invalid field gives 422 with the error on the field and the draft unchanged')]
    public function testAnInvalidFieldIsRefused(array $overrides, string $errorSelector): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $before = self::draftState($draft->getId());

        self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData($overrides));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists($errorSelector);
        self::assertSame($before, self::draftState($draft->getId()));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function validBoundaryProvider(): iterable
    {
        yield 'access info of 255 characters' => [['accessInfo' => str_repeat('a', 255)]];
        yield 'comment of 1000 characters' => [['comment' => str_repeat('a', 1000)]];
        yield 'no phone' => [['contactPhone' => '']];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('validBoundaryProvider')]
    #[TestDox('F18: the bounds (255, 1000 characters, no phone) are accepted')]
    public function testTheFieldBoundsAreAccepted(array $overrides): void
    {
        ['laptop' => $laptop] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::stepOneDraft($user, $laptop);
        $this->client->loginUser($user);

        self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData($overrides));

        self::assertResponseRedirects(\sprintf('/requests/%d/summary', $draft->getId()), Response::HTTP_SEE_OTHER);
    }

    /**
     * @return iterable<string, array{list<array{date: string, startTime: string, endTime: string}>}>
     */
    public static function invalidSlotsProvider(): iterable
    {
        $slot = static fn (string $date, string $start = '09:00', string $end = '12:00'): array => ['date' => $date, 'startTime' => $start, 'endTime' => $end];

        yield 'no slot' => [[]];
        yield 'six slots' => [array_map(static fn (int $day): array => $slot(\sprintf('2027-01-%02d', 10 + $day)), range(0, 5))];
        yield 'slot in the past' => [[$slot('2027-01-03')]];
        yield 'slot beyond 30 days' => [[$slot('2027-02-05')]];
        yield 'end before start' => [[$slot('2027-01-10', '12:00', '09:00')]];
        yield 'identical slots' => [[$slot('2027-01-10'), $slot('2027-01-10')]];
    }

    /**
     * @param list<array{date: string, startTime: string, endTime: string}> $slots
     */
    #[DataProvider('invalidSlotsProvider')]
    #[TestDox('F19: invalid slots give 422 with the error on the slots and the draft unchanged')]
    public function testInvalidSlotsAreRefused(array $slots): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $before = self::draftState($draft->getId());

        self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData(['slots' => $slots]));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#pickup_location_slots_error');
        self::assertSame($before, self::draftState($draft->getId()));
    }

    #[TestDox('F19: five distinct valid slots are accepted')]
    public function testFiveDistinctSlotsAreAccepted(): void
    {
        ['laptop' => $laptop] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::stepOneDraft($user, $laptop);
        $this->client->loginUser($user);
        $slots = array_map(static fn (int $day): array => ['date' => \sprintf('2027-01-%02d', 10 + $day), 'startTime' => '09:00', 'endTime' => '12:00'], range(0, 4));

        self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData(['slots' => $slots]));

        self::assertResponseRedirects(\sprintf('/requests/%d/summary', $draft->getId()), Response::HTTP_SEE_OTHER);
        self::assertCount(5, self::draftState($draft->getId())['slots']);
    }

    #[TestDox('F20: a new valid step 2 replaces the address and the coordinates')]
    public function testANewStepTwoReplacesTheAddress(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);

        self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData());

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        $state = self::draftState($draft->getId());
        self::assertSame('10 rue de la Paix', $state['street']);
        self::assertSame('75002', $state['postalCode']);
        self::assertSame('Paris', $state['city']);
        self::assertEqualsWithDelta(48.8698, $state['latitude'], 0.00001);
        self::assertEqualsWithDelta(2.3317, $state['longitude'], 0.00001);
    }

    #[TestDox('F21: an invalid CSRF token on step 2 is refused, the draft is unchanged and nothing is geocoded')]
    public function testAnInvalidCsrfTokenIsRefused(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);
        $before = self::draftState($draft->getId());

        self::submitForm($this->client, 'pickup_location', \sprintf('/requests/%d/location', $draft->getId()), self::locationData(), 'invalid');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame($before, self::draftState($draft->getId()));
        self::assertEqualsWithDelta(45.764, $before['latitude'], 0.00001);
    }
}
