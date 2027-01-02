<?php

declare(strict_types=1);

namespace App\Enum;

/** Where a refund stands for the requester. Derived from the payment, not stored. */
enum RefundState: string
{
    case Pending = 'pending';
    case Refunded = 'refunded';
    case Failed = 'failed';
}
