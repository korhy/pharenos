<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\DeviceCategory;
use App\Enum\PickupStatus;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Filter of « Mes demandes » (GET form): status, creation dates (both inclusive) and category.
 */
final class PickupRequestFilter
{
    public ?PickupStatus $status = null;

    public ?\DateTimeImmutable $createdFrom = null;

    public ?\DateTimeImmutable $createdTo = null;

    public ?DeviceCategory $category = null;

    #[Assert\Callback]
    public function validateDateRange(ExecutionContextInterface $context): void
    {
        if (null !== $this->createdFrom && null !== $this->createdTo && $this->createdFrom > $this->createdTo) {
            $context->buildViolation('my_requests.filter.date_range_invalid')
                ->atPath('createdTo')
                ->addViolation();
        }
    }

    /** A malformed or inconsistent date range is ignored as a whole. */
    public function withoutDates(): void
    {
        $this->createdFrom = null;
        $this->createdTo = null;
    }
}
