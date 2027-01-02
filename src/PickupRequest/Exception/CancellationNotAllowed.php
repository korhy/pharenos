<?php

declare(strict_types=1);

namespace App\PickupRequest\Exception;

/**
 * The status of the request no longer allows its cancellation.
 */
final class CancellationNotAllowed extends \RuntimeException
{
}
