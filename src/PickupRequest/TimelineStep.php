<?php

declare(strict_types=1);

namespace App\PickupRequest;

use App\Enum\PickupStatus;

/**
 * One step of the request timeline; `reachedAt` is null while the step is upcoming (or undocumented).
 */
final readonly class TimelineStep
{
    public function __construct(
        public PickupStatus $status,
        public TimelineStepState $state,
        public ?\DateTimeImmutable $reachedAt,
    ) {
    }
}
