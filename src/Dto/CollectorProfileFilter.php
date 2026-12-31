<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\CollectorStatus;

/**
 * Search of the collector profile list (GET filter form): the pending applications by default.
 */
final class CollectorProfileFilter
{
    /** Null lists every status. */
    public ?CollectorStatus $status = CollectorStatus::Pending;
}
