<?php

declare(strict_types=1);

namespace App\Entity;

use App\Admin\AdminAuditable;
use App\Repository\DeviceCategoryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DeviceCategoryRepository::class)]
#[ORM\Table(name: 'device_category')]
#[UniqueEntity(fields: ['name'], message: 'device_category.name.already_used', errorPath: 'name')]
class DeviceCategory implements AdminAuditable
{
    /** Bounds of the unit price, in cents (0,01 € to 10 000 €). */
    public const int MAX_PRICE_CENTS = 1_000_000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank(message: 'device_category.name.not_blank')]
    #[Assert\Length(max: 100, maxMessage: 'device_category.name.too_long')]
    private string $name = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /** Unit price in cents. Uninitialized until set, so that NotNull reports a missing form value (the column stays NOT NULL). */
    #[ORM\Column]
    #[Assert\NotNull(message: 'device_category.price.not_blank')]
    #[Assert\Positive(message: 'device_category.price.out_of_range')]
    #[Assert\LessThanOrEqual(self::MAX_PRICE_CENTS, message: 'device_category.price.out_of_range')]
    private int $priceCents;

    #[ORM\Column(options: ['default' => false])]
    private bool $isBulky = false;

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $description = null === $description ? null : trim($description);
        $this->description = '' === $description ? null : $description;

        return $this;
    }

    public function getPriceCents(): ?int
    {
        return $this->priceCents ?? null;
    }

    public function setPriceCents(?int $priceCents): static
    {
        if (null === $priceCents) {
            unset($this->priceCents);
        } else {
            $this->priceCents = $priceCents;
        }

        return $this;
    }

    public function isBulky(): bool
    {
        return $this->isBulky;
    }

    public function setIsBulky(bool $isBulky): static
    {
        $this->isBulky = $isBulky;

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
}
