<?php

declare(strict_types=1);

namespace App\Collector\Exception;

/** The status of the profile no longer allows the decision or the resubmission. */
final class ReviewNotAllowed extends \DomainException
{
}
