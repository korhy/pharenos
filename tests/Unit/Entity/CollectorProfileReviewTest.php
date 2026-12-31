<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Enum\CollectorStatus;
use App\Enum\VehicleType;
use App\Geo\GeoPoint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class CollectorProfileReviewTest extends TestCase
{
    #[TestDox('U1: approving records the status, the date and the administrator')]
    public function testApprovingRecordsTheValidation(): void
    {
        $profile = self::profile(CollectorStatus::Pending);
        $admin = self::user();
        $at = new \DateTimeImmutable('2027-01-04 10:00:00');

        $profile->approve($admin, $at);

        self::assertSame(
            [CollectorStatus::Approved, $at, $admin, null],
            [$profile->getStatus(), $profile->getValidatedAt(), $profile->getValidatedBy(), $profile->getRejectionReason()],
        );
    }

    /**
     * @return iterable<string, array{CollectorStatus}>
     */
    public static function rejectableProvider(): iterable
    {
        yield 'refusal of a pending profile' => [CollectorStatus::Pending];
        yield 'withdrawal of an approved profile' => [CollectorStatus::Approved];
    }

    #[DataProvider('rejectableProvider')]
    #[TestDox('U1: rejecting records the reason and erases the validation')]
    public function testRejectingRecordsTheReason(CollectorStatus $from): void
    {
        $profile = self::profile($from);

        $profile->reject('Dossier incomplet');

        self::assertSame(
            [CollectorStatus::Rejected, null, null, 'Dossier incomplet'],
            [$profile->getStatus(), $profile->getValidatedAt(), $profile->getValidatedBy(), $profile->getRejectionReason()],
        );
    }

    #[TestDox('U1: resubmitting makes a new pending application, without reason, keeping the payment account')]
    public function testResubmittingMakesANewApplication(): void
    {
        $profile = self::profile(CollectorStatus::Rejected);
        $at = new \DateTimeImmutable('2027-01-04 10:00:00');

        self::resubmit($profile, $at);

        self::assertSame(
            [CollectorStatus::Pending, null, '55208131766522', 'Lyon', $at, $at, 'acct_test_1'],
            [$profile->getStatus(), $profile->getRejectionReason(), $profile->getSiret(), $profile->getBaseCity(), $profile->getAppliedAt(), $profile->getCharterAcceptedAt(), $profile->getPaymentAccountId()],
        );
    }

    /**
     * @return iterable<string, array{CollectorStatus, string}>
     */
    public static function forbiddenProvider(): iterable
    {
        yield 'approve an approved profile' => [CollectorStatus::Approved, 'approve'];
        yield 'approve a rejected profile' => [CollectorStatus::Rejected, 'approve'];
        yield 'reject a rejected profile' => [CollectorStatus::Rejected, 'reject'];
        yield 'resubmit a pending profile' => [CollectorStatus::Pending, 'resubmit'];
        yield 'resubmit an approved profile' => [CollectorStatus::Approved, 'resubmit'];
    }

    #[DataProvider('forbiddenProvider')]
    #[TestDox('U1: a forbidden transition throws a LogicException and changes nothing')]
    public function testAForbiddenTransitionChangesNothing(CollectorStatus $from, string $transition): void
    {
        $profile = self::profile($from);
        $before = clone $profile;
        $later = new \DateTimeImmutable('2027-02-01 10:00:00');

        try {
            match ($transition) {
                'approve' => $profile->approve(self::user(), $later),
                'reject' => $profile->reject('Autre motif'),
                default => self::resubmit($profile, $later),
            };
            self::fail('The transition should be forbidden.');
        } catch (\LogicException) {
        }

        self::assertEquals($before, $profile);
    }

    /** The plan leaves the arguments open: same order as the constructor. */
    private static function resubmit(CollectorProfile $profile, \DateTimeImmutable $at): void
    {
        $profile->resubmit('55208131766522', VehicleType::Van, 20, '69002', 'Lyon', new GeoPoint(45.764, 4.8357), $at);
    }

    /** Reaches the status through the transitions themselves. */
    private static function profile(CollectorStatus $status): CollectorProfile
    {
        $profile = new CollectorProfile(self::user(), '73282932000074', VehicleType::Car, 10, '75002', 'Paris', new GeoPoint(48.8566, 2.3522), new \DateTimeImmutable('2026-12-01'));
        $profile->attachPaymentAccount('acct_test_1')->setPayoutsEnabled(true);
        if (CollectorStatus::Approved === $status) {
            $profile->approve(self::user(), new \DateTimeImmutable('2026-12-02'));
        }
        if (CollectorStatus::Rejected === $status) {
            $profile->reject('Motif initial');
        }

        return $profile;
    }

    private static function user(): User
    {
        return new User(new \DateTimeImmutable('2026-12-01'));
    }
}
