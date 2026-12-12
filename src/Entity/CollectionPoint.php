<?php

declare(strict_types=1);

namespace App\Entity;

use App\Admin\AdminAuditable;
use App\Enum\CollectionPointType;
use App\Geo\GeoPoint;
use App\Repository\CollectionPointRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CollectionPointRepository::class)]
#[ORM\Table(name: 'collection_point')]
#[ORM\Index(name: 'idx_collection_point_coordinates', columns: ['latitude', 'longitude'])]
#[ORM\Index(name: 'idx_collection_point_is_active', columns: ['is_active'])]
class CollectionPoint implements AdminAuditable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'collection_point.name.not_blank')]
    #[Assert\Length(max: 150, maxMessage: 'collection_point.name.too_long')]
    private string $name = '';

    #[ORM\Column(length: 20, enumType: CollectionPointType::class)]
    private CollectionPointType $type = CollectionPointType::Dechetterie;

    #[ORM\Column]
    #[Assert\NotBlank(message: 'collection_point.street.not_blank')]
    #[Assert\Length(max: 255, maxMessage: 'collection_point.street.too_long')]
    private string $street = '';

    #[ORM\Column(length: 10)]
    #[Assert\NotBlank(message: 'collection_point.postal_code.not_blank')]
    #[Assert\Regex(pattern: '/^\d{5}$/D', message: 'collection_point.postal_code.invalid')]
    private string $postalCode = '';

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'collection_point.city.not_blank')]
    #[Assert\Length(max: 120, maxMessage: 'collection_point.city.too_long')]
    private string $city = '';

    /** DECIMAL(10,7) as a string; use getGeoPoint() / locate(). */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 7)]
    private string $latitude = '0.0000000';

    /** DECIMAL(10,7) as a string; use getGeoPoint() / locate(). */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 7)]
    private string $longitude = '0.0000000';

    #[ORM\Column(nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'collection_point.opening_hours.too_long')]
    private ?string $openingHours = null;

    /** Origin of imported points; null for points created in the administration. */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $source = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    /** @var Collection<int, DeviceCategory> */
    #[ORM\ManyToMany(targetEntity: DeviceCategory::class)]
    #[ORM\JoinTable(name: 'collection_point_device_category')]
    #[ORM\JoinColumn(name: 'collection_point_id', nullable: false, onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'device_category_id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\Count(min: 1, minMessage: 'collection_point.accepted_categories.at_least_one')]
    private Collection $acceptedCategories;

    public function __construct()
    {
        $this->acceptedCategories = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = trim($name ?? '');

        return $this;
    }

    public function getType(): CollectionPointType
    {
        return $this->type;
    }

    public function setType(CollectionPointType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getStreet(): string
    {
        return $this->street;
    }

    public function setStreet(?string $street): static
    {
        $this->street = trim($street ?? '');

        return $this;
    }

    public function getPostalCode(): string
    {
        return $this->postalCode;
    }

    public function setPostalCode(?string $postalCode): static
    {
        $this->postalCode = trim($postalCode ?? '');

        return $this;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
    {
        $this->city = trim($city ?? '');

        return $this;
    }

    public function getGeoPoint(): GeoPoint
    {
        return new GeoPoint((float) $this->latitude, (float) $this->longitude);
    }

    public function locate(GeoPoint $geoPoint): static
    {
        ['latitude' => $this->latitude, 'longitude' => $this->longitude] = $geoPoint->toDecimalStrings();

        return $this;
    }

    public function getOpeningHours(): ?string
    {
        return $this->openingHours;
    }

    public function setOpeningHours(?string $openingHours): static
    {
        $openingHours = null === $openingHours ? null : trim($openingHours);
        $this->openingHours = '' === $openingHours ? null : $openingHours;

        return $this;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function setSource(?string $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    /**
     * @return Collection<int, DeviceCategory>
     */
    public function getAcceptedCategories(): Collection
    {
        return $this->acceptedCategories;
    }

    public function addAcceptedCategory(DeviceCategory $category): static
    {
        if (!$this->acceptedCategories->contains($category)) {
            $this->acceptedCategories->add($category);
        }

        return $this;
    }

    public function removeAcceptedCategory(DeviceCategory $category): static
    {
        $this->acceptedCategories->removeElement($category);

        return $this;
    }
}
