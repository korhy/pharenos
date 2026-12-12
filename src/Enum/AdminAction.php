<?php

declare(strict_types=1);

namespace App\Enum;

enum AdminAction: string
{
    case Created = 'created';
    case Updated = 'updated';
}
