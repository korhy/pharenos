<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Search of the device category list (GET filter form).
 */
final class DeviceCategoryFilter
{
    public ?string $query = null;
}
