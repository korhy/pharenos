<?php

declare(strict_types=1);

namespace App\PickupRequest;

enum TimelineStepState: string
{
    case Done = 'done';
    case Current = 'current';
    case Upcoming = 'upcoming';

    public function isCurrent(): bool
    {
        return self::Current === $this;
    }

    public function isUpcoming(): bool
    {
        return self::Upcoming === $this;
    }
}
