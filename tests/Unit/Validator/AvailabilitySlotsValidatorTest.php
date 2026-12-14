<?php

declare(strict_types=1);

namespace App\Tests\Unit\Validator;

use App\Dto\LocationData;
use App\Dto\SlotData;
use App\Validator\AvailabilitySlots;
use App\Validator\AvailabilitySlotsValidator;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * Now is 2027-01-04 10:00 (Europe/Paris). The constraint is a class constraint on LocationData,
 * its violations are reported on the `slots` path.
 *
 * @extends ConstraintValidatorTestCase<AvailabilitySlotsValidator>
 */
final class AvailabilitySlotsValidatorTest extends ConstraintValidatorTestCase
{
    protected function createValidator(): ConstraintValidatorInterface
    {
        return new AvailabilitySlotsValidator(new MockClock('2027-01-04 10:00:00', 'Europe/Paris'));
    }

    #[TestDox('U3: two slots on 2027-01-10 are accepted')]
    public function testValidSlotsAreAccepted(): void
    {
        $this->validator->validate(self::location([
            self::slot('2027-01-10', '09:00', '12:00'),
            self::slot('2027-01-10', '14:00', '18:00'),
        ]), new AvailabilitySlots());

        $this->assertNoViolation();
    }

    #[TestDox('U3: a slot the same day, later than now, is accepted')]
    public function testASlotTheSameDayLaterThanNowIsAccepted(): void
    {
        $this->validator->validate(self::location([self::slot('2027-01-04', '10:30', '11:00')]), new AvailabilitySlots());

        $this->assertNoViolation();
    }

    #[TestDox('U4: a slot starting before now or exactly now is refused')]
    public function testAPastSlotIsRefused(): void
    {
        $this->validator->validate(self::location([self::slot('2027-01-04', '09:00', '09:30')]), new AvailabilitySlots());
        $this->assertSingleSlotsViolation();
    }

    #[TestDox('U4: a slot starting exactly now is refused')]
    public function testASlotStartingNowIsRefused(): void
    {
        $this->validator->validate(self::location([self::slot('2027-01-04', '10:00', '11:00')]), new AvailabilitySlots());
        $this->assertSingleSlotsViolation();
    }

    #[TestDox('U5: a slot starting exactly now + 30 days is accepted')]
    public function testTheThirtyDayBoundIsIncluded(): void
    {
        $this->validator->validate(self::location([self::slot('2027-02-03', '10:00', '12:00')]), new AvailabilitySlots());

        $this->assertNoViolation();
    }

    #[TestDox('U5: a slot starting one minute after now + 30 days is refused')]
    public function testOneMinuteAfterTheThirtyDaysIsRefused(): void
    {
        $this->validator->validate(self::location([self::slot('2027-02-03', '10:01', '12:00')]), new AvailabilitySlots());
        $this->assertSingleSlotsViolation();
    }

    #[TestDox('U5: a slot the day after the bound is refused')]
    public function testTheDayAfterTheBoundIsRefused(): void
    {
        $this->validator->validate(self::location([self::slot('2027-02-04', '09:00', '12:00')]), new AvailabilitySlots());
        $this->assertSingleSlotsViolation();
    }

    #[TestDox('U6: an end equal to the start is refused')]
    public function testAnEndEqualToTheStartIsRefused(): void
    {
        $this->validator->validate(self::location([self::slot('2027-01-10', '09:00', '09:00')]), new AvailabilitySlots());
        $this->assertSingleSlotsViolation();
    }

    #[TestDox('U6: an end before the start is refused')]
    public function testAnEndBeforeTheStartIsRefused(): void
    {
        $this->validator->validate(self::location([self::slot('2027-01-10', '12:00', '09:00')]), new AvailabilitySlots());
        $this->assertSingleSlotsViolation();
    }

    #[TestDox('U7: two identical slots are refused')]
    public function testTwoIdenticalSlotsAreRefused(): void
    {
        $this->validator->validate(self::location([
            self::slot('2027-01-10', '09:00', '12:00'),
            self::slot('2027-01-10', '09:00', '12:00'),
        ]), new AvailabilitySlots());
        $this->assertSingleSlotsViolation();
    }

    #[TestDox('U7: two slots with the same start but different ends are accepted')]
    public function testTheSameStartWithDifferentEndsIsAccepted(): void
    {
        $this->validator->validate(self::location([
            self::slot('2027-01-10', '09:00', '12:00'),
            self::slot('2027-01-10', '09:00', '13:00'),
        ]), new AvailabilitySlots());

        $this->assertNoViolation();
    }

    private function assertSingleSlotsViolation(): void
    {
        $violations = $this->context->getViolations();
        self::assertCount(1, $violations);
        self::assertStringEndsWith('slots', $violations->get(0)->getPropertyPath());
    }

    /**
     * @param list<SlotData> $slots
     */
    private static function location(array $slots): LocationData
    {
        $location = new LocationData();
        $location->slots = $slots;

        return $location;
    }

    private static function slot(string $date, string $start, string $end): SlotData
    {
        $zone = new \DateTimeZone('Europe/Paris');
        $slot = new SlotData();
        $slot->date = new \DateTimeImmutable($date, $zone);
        $slot->startTime = new \DateTimeImmutable($start, $zone);
        $slot->endTime = new \DateTimeImmutable($end, $zone);

        return $slot;
    }
}
