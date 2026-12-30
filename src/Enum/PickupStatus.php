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

    public function isCancelled(): bool
    {
        return self::Cancelled === $this;
    }

    /** Cancelled or expired: the request left the nominal path. */
    public function isEnded(): bool
    {
        return \in_array($this, [self::Cancelled, self::Expired], true);
    }

    /** A collector holds the request (accepted, and not yet cancelled or withdrawn). */
    public function hasCollector(): bool
    {
        return \in_array($this, [self::Accepted, self::Collected, self::Deposited, self::Closed], true);
    }

    /** The devices have been dropped at a collection point. */
    public function hasDeposit(): bool
    {
        return \in_array($this, [self::Deposited, self::Closed], true);
    }

    /** Translation key of the French label. */
    public function label(): string
    {
        return 'pickup_request.status.'.$this->value;
    }
}
