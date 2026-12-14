<?php

declare(strict_types=1);

namespace App\Enum;

enum ItemCondition: string
{
    case Working = 'working';
    case OutOfOrder = 'out_of_order';

    /** Translation key of the French label. */
    public function label(): string
    {
        return 'pickup_item.condition.'.$this->value;
    }
}
