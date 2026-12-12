<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\CollectionPointType;

/**
 * Search and type filter of the collection point list (GET filter form).
 */
final class CollectionPointFilter
{
    public ?string $query = null;

    public ?CollectionPointType $type = null;
}
