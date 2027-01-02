<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PickupStatus;
use App\Geo\GeoPoint;
use App\Repository\PickupRequestRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The aggregate root of a pickup. Address, reference and frozen prices stay empty while it is a
 * draft. The status changes through the `pickup_request` workflow only.
 */
#[ORM\Entity(repositoryClass: PickupRequestRepository::class)]
#[ORM\Table(name: 'pickup_request')]
#[ORM\Index(name: 'idx_pickup_request_status', columns: ['status'])]
#[ORM\Index(name: 'idx_pickup_request_coordinates', columns: ['latitude', 'longitude'])]
#[ORM\Index(name: 'idx_pickup_request_created_at', columns: ['created_at'])]
class PickupRequest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Assigned at publication (PublishListener). */
    #[ORM\Column(length: 20, unique: true, nullable: true)]
    private ?string $reference = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $requester;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $collector = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?CollectionPoint $collectionPoint = null;

    #[ORM\Column(length: 20, enumType: PickupStatus::class, options: ['default' => 'draft'])]
    private PickupStatus $status = PickupStatus::Draft;

    #[ORM\Column(nullable: true)]
    private ?string $street = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $postalCode = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $city = null;

    /** DECIMAL(10,7) as a string; use locate(). */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 7, nullable: true)]
    private ?string $latitude = null;

    /** DECIMAL(10,7) as a string; use locate(). */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 7, nullable: true)]
    private ?string $longitude = null;

    #[ORM\Column(nullable: true)]
    private ?string $accessInfo = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $contactPhone = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comment = null;

    /** Hashed (security.md). Used by a later feature. */
    #[ORM\Column(nullable: true)]
    private ?string $handoverCode = null;

    #[ORM\Column(nullable: true)]
    private ?string $depositProofFile = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Start of the 30-day expiry. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $acceptedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $collectedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $depositedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(nullable: true)]
    private ?string $cancelReason = null;

    /** @var Collection<int, PickupItem> */
    #[ORM\OneToMany(targetEntity: PickupItem::class, mappedBy: 'pickupRequest', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $items;

    /** @var Collection<int, AvailabilitySlot> */
    #[ORM\OneToMany(targetEntity: AvailabilitySlot::class, mappedBy: 'pickupRequest', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['startAt' => 'ASC'])]
    private Collection $availabilitySlots;

    #[ORM\OneToOne(targetEntity: Payment::class, mappedBy: 'pickupRequest', cascade: ['persist', 'remove'])]
    private ?Payment $payment = null;

    public function __construct(User $requester, \DateTimeImmutable $createdAt)
    {
        $this->requester = $requester;
        $this->createdAt = $createdAt;
        $this->items = new ArrayCollection();
        $this->availabilitySlots = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(string $reference): static
    {
        $this->reference = $reference;

        return $this;
    }

    public function getRequester(): User
    {
        return $this->requester;
    }

    public function getCollector(): ?User
    {
        return $this->collector;
    }

    public function getCollectionPoint(): ?CollectionPoint
    {
        return $this->collectionPoint;
    }

    public function getStatus(): PickupStatus
    {
        return $this->status;
    }

    /**
     * Reserved for the workflow marking store (it needs a public setter). Application code never
     * calls it: every change goes through WorkflowInterface::apply() (CLAUDE.md rule 11).
     */
    public function setStatus(PickupStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isDraft(): bool
    {
        return PickupStatus::Draft === $this->status;
    }

    public function getStreet(): ?string
    {
        return $this->street;
    }

    public function setStreet(?string $street): static
    {
        $this->street = $street;

        return $this;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function setPostalCode(?string $postalCode): static
    {
        $this->postalCode = $postalCode;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getLatitude(): ?string
    {
        return $this->latitude;
    }

    public function getLongitude(): ?string
    {
        return $this->longitude;
    }

    public function locate(GeoPoint $geoPoint): static
    {
        ['latitude' => $this->latitude, 'longitude' => $this->longitude] = $geoPoint->toDecimalStrings();

        return $this;
    }

    public function isLocated(): bool
    {
        return null !== $this->street && null !== $this->latitude && null !== $this->longitude;
    }

    public function getAccessInfo(): ?string
    {
        return $this->accessInfo;
    }

    public function setAccessInfo(?string $accessInfo): static
    {
        $this->accessInfo = $accessInfo;

        return $this;
    }

    public function getContactPhone(): ?string
    {
        return $this->contactPhone;
    }

    public function setContactPhone(?string $contactPhone): static
    {
        $this->contactPhone = $contactPhone;

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function markPublished(string $reference, \DateTimeImmutable $publishedAt): static
    {
        $this->reference = $reference;
        $this->publishedAt = $publishedAt;

        return $this;
    }

    /**
     * Labels of the devices whose category was deactivated: such a draft cannot be paid (CDC §7).
     *
     * @return list<string>
     */
    public function getInactiveItemLabels(): array
    {
        $labels = [];
        foreach ($this->items as $item) {
            if (!$item->getDeviceCategory()->isActive()) {
                $labels[] = $item->getLabel();
            }
        }

        return $labels;
    }

    /** Total number of devices (sum of the item quantities). */
    public function getDeviceCount(): int
    {
        $count = 0;
        foreach ($this->items as $item) {
            $count += $item->getQuantity();
        }

        return $count;
    }

    /**
     * Distinct category names of the items, in item order.
     *
     * @return list<string>
     */
    public function getCategoryNames(): array
    {
        $names = [];
        foreach ($this->items as $item) {
            $names[$item->getDeviceCategory()->getName()] = true;
        }

        return array_map(strval(...), array_keys($names));
    }

    /**
     * @return Collection<int, PickupItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function addItem(PickupItem $item): static
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
            $item->setPickupRequest($this);
        }

        return $this;
    }

    public function removeItem(PickupItem $item): static
    {
        $this->items->removeElement($item);

        return $this;
    }

    /**
     * @return Collection<int, AvailabilitySlot>
     */
    public function getAvailabilitySlots(): Collection
    {
        return $this->availabilitySlots;
    }

    public function addAvailabilitySlot(AvailabilitySlot $slot): static
    {
        if (!$this->availabilitySlots->contains($slot)) {
            $this->availabilitySlots->add($slot);
            $slot->setPickupRequest($this);
        }

        return $this;
    }

    public function removeAvailabilitySlot(AvailabilitySlot $slot): static
    {
        $this->availabilitySlots->removeElement($slot);

        return $this;
    }

    public function markCancelled(string $reason, \DateTimeImmutable $cancelledAt): static
    {
        $this->cancelReason = $reason;
        $this->cancelledAt = $cancelledAt;

        return $this;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getCancelReason(): ?string
    {
        return $this->cancelReason;
    }

    public function getPayment(): ?Payment
    {
        return $this->payment;
    }

    public function attachPayment(Payment $payment): static
    {
        $this->payment = $payment;

        return $this;
    }
}
