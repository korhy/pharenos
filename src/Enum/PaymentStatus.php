<?php

declare(strict_types=1);

namespace App\Enum;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Transferred = 'transferred';
    case Refunded = 'refunded';

    /** The requester was charged: paid, then transferred or refunded (anything but pending). */
    public function isCharged(): bool
    {
        return self::Pending !== $this;
    }
}
