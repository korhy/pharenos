<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Class constraint of LocationData: every slot starts in the future and at most 30 days from now,
 * ends after it starts, and no two slots are identical. Violations are reported on `slots`.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AvailabilitySlots extends Constraint
{
    public string $pastMessage = 'availability_slot.start.in_the_past';
    public string $tooFarMessage = 'availability_slot.start.too_far';
    public string $endBeforeStartMessage = 'availability_slot.end.before_start';
    public string $duplicateMessage = 'availability_slot.duplicate';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
