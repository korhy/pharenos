<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * The payment provider could not be reached or is not configured.
 */
final class PaymentGatewayUnavailable extends \RuntimeException
{
}
