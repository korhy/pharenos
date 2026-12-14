<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AvailabilitySlotRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AvailabilitySlotRepository::class)]
#[ORM\Table(name: 'availability_slot')]
class AvailabilitySlot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'availabilitySlots')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private PickupRequest $pickupRequest;

    #[ORM\Column]
    private \DateTimeImmutable $startAt;

    #[ORM\Column]
    private \DateTimeImmutable $endAt;

    #[ORM\Column(options: ['default' => false])]
    private bool $isSelected = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPickupRequest(): PickupRequest
    {
        return $this->pickupRequest;
    }

    public function setPickupRequest(PickupRequest $pickupRequest): static
    {
        $this->pickupRequest = $pickupRequest;

        return $this;
    }

    public function getStartAt(): \DateTimeImmutable
    {
        return $this->startAt;
    }

    public function setStartAt(\DateTimeImmutable $startAt): static
    {
        $this->startAt = $startAt;

        return $this;
    }

    public function getEndAt(): \DateTimeImmutable
    {
        return $this->endAt;
    }

    public function setEndAt(\DateTimeImmutable $endAt): static
    {
        $this->endAt = $endAt;

        return $this;
    }

    public function isSelected(): bool
    {
        return $this->isSelected;
    }
}
