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
