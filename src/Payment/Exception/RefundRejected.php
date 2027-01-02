<?php

declare(strict_types=1);

namespace App\Payment\Exception;

/**
 * Stripe refuses the refund: sending it again would fail the same way.
 */
final class RefundRejected extends \RuntimeException
{
}
