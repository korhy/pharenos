<?php

declare(strict_types=1);

namespace App\Enum;

enum PickupStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Accepted = 'accepted';
    case Collected = 'collected';
    case Deposited = 'deposited';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    /** Statuses that count towards the cap of 5 open requests (CDC §7). */
    public function isOpen(): bool
    {
        return \in_array($this, [self::Published, self::Accepted, self::Collected, self::Deposited], true);
    }

    /** Translation key of the French label. */
    public function label(): string
    {
        return 'pickup_request.status.'.$this->value;
    }
}
