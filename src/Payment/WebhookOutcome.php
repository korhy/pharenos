<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * What the application did with a verified webhook. Stripe always gets a 200 whichever it is.
 */
enum WebhookOutcome
{
    /** Recorded and handed to Messenger. */
    case Queued;
    /** Already recorded: nothing to do (idempotence). */
    case Duplicate;
    /** Concerns none of our current payments: acknowledged, not stored. */
    case Ignored;
}
