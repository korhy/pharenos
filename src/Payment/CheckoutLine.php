<?php

declare(strict_types=1);

namespace App\Payment;

final readonly class CheckoutLine
{
    public function __construct(
        public string $label,
        public int $unitAmountCents,
        public int $quantity,
    ) {
    }
}
