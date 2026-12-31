<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * State of a collector's Stripe account, computed from the profile (never stored).
 */
enum PayoutAccountStatus: string
{
    case NotCreated = 'not_created';
    /** Onboarding unfinished, or Stripe needs more information. */
    case Incomplete = 'incomplete';
    case Ready = 'ready';

    /** Translation key of the French label. */
    public function label(): string
    {
        return 'payout_account.status.'.$this->value;
    }
}
