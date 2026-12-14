<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ItemCondition;
use App\Repository\PickupItemRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PickupItemRepository::class)]
#[ORM\Table(name: 'pickup_item')]
class PickupItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private PickupRequest $pickupRequest;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private DeviceCategory $deviceCategory;

    #[ORM\Column(length: 150)]
    private string $label = '';

    #[ORM\Column(type: 'smallint', options: ['default' => 1])]
    private int $quantity = 1;

    /** « condition » is a reserved word in MariaDB: the column name is quoted. */
    #[ORM\Column(name: '`condition`', length: 20, enumType: ItemCondition::class)]
    private ItemCondition $condition = ItemCondition::Working;

    /** Null while the request is a draft; frozen when the payment is launched. */
    #[ORM\Column(nullable: true)]
    private ?int $unitPriceCents = null;

    #[ORM\Column(nullable: true)]
    private ?string $photoFile = null;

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

    public function getDeviceCategory(): DeviceCategory
    {
        return $this->deviceCategory;
    }

    public function setDeviceCategory(DeviceCategory $deviceCategory): static
    {
        $this->deviceCategory = $deviceCategory;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): static
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getCondition(): ItemCondition
    {
        return $this->condition;
    }

    public function setCondition(ItemCondition $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function getUnitPriceCents(): ?int
    {
        return $this->unitPriceCents;
    }

    public function setUnitPriceCents(?int $unitPriceCents): static
    {
        $this->unitPriceCents = $unitPriceCents;

        return $this;
    }

    public function getPhotoFile(): ?string
    {
        return $this->photoFile;
    }
}
