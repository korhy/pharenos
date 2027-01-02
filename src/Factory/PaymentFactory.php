<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Payment;
use App\Enum\PaymentStatus;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Payment>
 */
final class PaymentFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Payment::class;
    }

    public function paid(): static
    {
        return $this->with([
            'status' => PaymentStatus::Paid,
            'paymentIntentId' => 'pi_test_'.self::faker()->unique()->regexify('[a-z0-9]{12}'),
            'paidAt' => new \DateTimeImmutable('-2 days'),
        ]);
    }

    /** A paid payment whose refund is asked for, not yet confirmed. */
    public function refundPending(): static
    {
        return $this->paid()->with(['refundRequestedAt' => new \DateTimeImmutable('-1 day')]);
    }

    public function refunded(): static
    {
        return $this->refundPending()->with([
            'status' => PaymentStatus::Refunded,
            'refundId' => 're_test_'.self::faker()->unique()->regexify('[a-z0-9]{12}'),
            'refundedAt' => new \DateTimeImmutable('-1 hour'),
        ]);
    }

    public function refundFailed(): static
    {
        return $this->refundPending()->with(['refundFailedAt' => new \DateTimeImmutable('-1 hour')]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'pickupRequest' => PickupRequestFactory::new(),
            'amountCents' => 5500,
            'platformFeeCents' => 1100,
            'collectorAmountCents' => 4400,
            'currency' => 'EUR',
            'status' => PaymentStatus::Pending,
            'checkoutSessionId' => 'cs_test_'.self::faker()->unique()->regexify('[a-z0-9]{12}'),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::withConstructor()->alwaysForce());
    }
}
