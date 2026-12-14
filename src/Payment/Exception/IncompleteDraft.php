<?php

declare(strict_types=1);

namespace App\Payment\Exception;

final class IncompleteDraft extends CheckoutRefused
{
    public function __construct()
    {
        parent::__construct('The draft is not complete.');
    }

    public function getTranslationKey(): string
    {
        return 'checkout.refused.incomplete_draft';
    }
}
