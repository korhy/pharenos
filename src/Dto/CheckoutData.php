<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Step 3: the requester confirms they erased the personal data of the devices (CDC §7.II.A).
 */
final class CheckoutData
{
    #[Assert\IsTrue(message: 'checkout.data_wipe.must_be_confirmed')]
    public bool $dataWipeConfirmed = false;
}
