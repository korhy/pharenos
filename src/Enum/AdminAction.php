<?php

declare(strict_types=1);

namespace App\Enum;

enum AdminAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    /** Decisions on a collector profile. */
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
}
