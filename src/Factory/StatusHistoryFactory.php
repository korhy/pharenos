<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\StatusHistory;
use App\Enum\PickupStatus;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * For the demo dataset and tests only: the application writes the history in StatusHistoryListener.
 *
 * @extends PersistentObjectFactory<StatusHistory>
 */
final class StatusHistoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return StatusHistory::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'pickupRequest' => PickupRequestFactory::new(),
            'actor' => null,
            'fromStatus' => PickupStatus::Draft,
            'toStatus' => PickupStatus::Published,
            'createdAt' => new \DateTimeImmutable('-1 hour'),
        ];
    }
}
