<?php

declare(strict_types=1);

namespace App\Enum;

enum CollectionPointType: string
{
    case Dechetterie = 'dechetterie';
    case RecyclingCenter = 'recycling_center';
    case DropOffPoint = 'drop_off_point';

    /** Translation key of the French label. */
    public function label(): string
    {
        return 'collection_point.type.'.$this->value;
    }
}
