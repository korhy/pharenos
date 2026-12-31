<?php

declare(strict_types=1);

namespace App\Collector\Exception;

/** A profile is only approved when its payout account can receive money (CDC §7.III.A). */
final class PayoutAccountNotReady extends \DomainException
{
}
