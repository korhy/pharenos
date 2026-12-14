<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\AvailabilitySlot;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One availability slot row of step 2: a day and a start/end time, in French local time.
 */
final class SlotData
{
    #[Assert\NotNull(message: 'availability_slot.date.not_blank')]
    public ?\DateTimeImmutable $date = null;

    #[Assert\NotNull(message: 'availability_slot.time.not_blank')]
    public ?\DateTimeImmutable $startTime = null;

    #[Assert\NotNull(message: 'availability_slot.time.not_blank')]
    public ?\DateTimeImmutable $endTime = null;

    public static function fromSlot(AvailabilitySlot $slot): self
    {
        $data = new self();
        $data->date = $slot->getStartAt();
        $data->startTime = $slot->getStartAt();
        $data->endTime = $slot->getEndAt();

        return $data;
    }

    public function startAt(): ?\DateTimeImmutable
    {
        return $this->combine($this->startTime);
    }

    public function endAt(): ?\DateTimeImmutable
    {
        return $this->combine($this->endTime);
    }

    private function combine(?\DateTimeImmutable $time): ?\DateTimeImmutable
    {
        if (null === $this->date || null === $time) {
            return null;
        }

        return new \DateTimeImmutable($this->date->format('Y-m-d').' '.$time->format('H:i:s'), new \DateTimeZone('Europe/Paris'));
    }
}
