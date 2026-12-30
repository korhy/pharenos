<?php

declare(strict_types=1);

namespace App\Enum;

enum CollectorStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /** Translation key of the French label. */
    public function label(): string
    {
        return 'collector_status.'.$this->value;
    }
}
