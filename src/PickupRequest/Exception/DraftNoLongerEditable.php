<?php

declare(strict_types=1);

namespace App\PickupRequest\Exception;

/**
 * The request left the draft status (published meanwhile): its steps can no longer be edited.
 */
final class DraftNoLongerEditable extends \DomainException
{
    public function __construct()
    {
        parent::__construct('The request is no longer a draft.');
    }
}
