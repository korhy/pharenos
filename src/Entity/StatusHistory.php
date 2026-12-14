<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PickupStatus;
use App\Repository\StatusHistoryRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * One row per workflow transition (CDC §5); written by StatusHistoryListener only.
 */
#[ORM\Entity(repositoryClass: StatusHistoryRepository::class)]
#[ORM\Table(name: 'status_history')]
class StatusHistory
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private PickupRequest $pickupRequest,
        /** Null for an automatic transition (webhook, scheduler). */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true)]
        private ?User $actor,
        #[ORM\Column(length: 20, nullable: true, enumType: PickupStatus::class)]
        private ?PickupStatus $fromStatus,
        #[ORM\Column(length: 20, enumType: PickupStatus::class)]
        private PickupStatus $toStatus,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPickupRequest(): PickupRequest
    {
        return $this->pickupRequest;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getFromStatus(): ?PickupStatus
    {
        return $this->fromStatus;
    }

    public function getToStatus(): PickupStatus
    {
        return $this->toStatus;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
