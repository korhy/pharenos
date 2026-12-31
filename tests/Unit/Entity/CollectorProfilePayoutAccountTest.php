<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Enum\PayoutAccountStatus;
use App\Enum\VehicleType;
use App\Geo\GeoPoint;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class CollectorProfilePayoutAccountTest extends TestCase
{
    #[TestDox('U1: the payout account is not created, then incomplete, then ready, and may become incomplete again')]
    public function testTheStatusFollowsTheAccount(): void
    {
        $profile = self::profile();
        self::assertSame(PayoutAccountStatus::NotCreated, $profile->getPayoutAccountStatus());

        $profile->attachPaymentAccount('acct_test_1');
        self::assertSame(PayoutAccountStatus::Incomplete, $profile->getPayoutAccountStatus());

        $profile->setPayoutsEnabled(true);
        self::assertSame(PayoutAccountStatus::Ready, $profile->getPayoutAccountStatus());

        $profile->setPayoutsEnabled(false);
        self::assertSame(PayoutAccountStatus::Incomplete, $profile->getPayoutAccountStatus());
    }

    #[TestDox('U1: an attached account is never replaced')]
    public function testAnAccountIsNeverReplaced(): void
    {
        $profile = self::profile()->attachPaymentAccount('acct_test_1');

        $this->expectException(\LogicException::class);

        $profile->attachPaymentAccount('acct_test_2');
    }

    private static function profile(): CollectorProfile
    {
        return new CollectorProfile(new User(new \DateTimeImmutable('2026-12-01')), '73282932000074', VehicleType::Car, 10, '75002', 'Paris', new GeoPoint(48.8566, 2.3522), new \DateTimeImmutable('2026-12-01'));
    }
}
