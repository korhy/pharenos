<?php

declare(strict_types=1);

namespace App\Enum;

enum VehicleType: string
{
    case CargoBike = 'cargo_bike';
    case Car = 'car';
    case Van = 'van';

    /** Translation key of the French label. */
    public function label(): string
    {
        return 'vehicle_type.'.$this->value;
    }
}
