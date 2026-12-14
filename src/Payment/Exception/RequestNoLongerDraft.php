<?php

declare(strict_types=1);

namespace App\Payment\Exception;

final class RequestNoLongerDraft extends CheckoutRefused
{
    public function __construct()
    {
        parent::__construct('The request is no longer a draft.');
    }

    public function getTranslationKey(): string
    {
        return 'checkout.refused.no_longer_draft';
    }
}
