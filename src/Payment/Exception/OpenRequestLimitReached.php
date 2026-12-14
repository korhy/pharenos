<?php

declare(strict_types=1);

namespace App\Payment\Exception;

final class OpenRequestLimitReached extends CheckoutRefused
{
    public function __construct()
    {
        parent::__construct('The requester already has 5 open requests.');
    }

    public function getTranslationKey(): string
    {
        return 'checkout.refused.open_request_limit';
    }
}
