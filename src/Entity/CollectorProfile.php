<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CollectorStatus;
use App\Enum\PayoutAccountStatus;
use App\Enum\VehicleType;
use App\Geo\GeoPoint;
use App\Repository\CollectorProfileRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Optional extension of an account (CDC §7.III.A): the profile alone grants nothing, ROLE_COLLECTOR
 * comes with the approval. The relation is one-way: Doctrine would load an inverse side with every User.
 */
#[ORM\Entity(repositoryClass: CollectorProfileRepository::class)]
#[ORM\Table(name: 'collector_profile')]
#[ORM\Index(name: 'idx_collector_profile_status', columns: ['status'])]
#[ORM\Index(name: 'idx_collector_profile_base_coordinates', columns: ['base_latitude', 'base_longitude'])]
class CollectorProfile
{
    public const array RADII_KM = [5, 10, 20, 50];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column(length: 20, enumType: CollectorStatus::class, options: ['default' => 'pending'])]
    private CollectorStatus $status = CollectorStatus::Pending;

    #[ORM\Column(length: 14, unique: true)]
    private string $siret;

    #[ORM\Column(length: 20, enumType: VehicleType::class)]
    private VehicleType $vehicleType;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $radiusKm;

    #[ORM\Column(length: 10)]
    private string $basePostalCode;

    #[ORM\Column(length: 120)]
    private string $baseCity;

    /** DECIMAL(10,7) as a string; use getGeoPoint() / setBase(). */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 7)]
    private string $baseLatitude;

    /** DECIMAL(10,7) as a string; use getGeoPoint() / setBase(). */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 7)]
    private string $baseLongitude;

    /** Stripe account id: the only payment data stored about the collector. */
    #[ORM\Column(length: 255, unique: true, nullable: true)]
    private ?string $paymentAccountId = null;

    /** Written on a signed webhook only. */
    #[ORM\Column(options: ['default' => false])]
    private bool $payoutsEnabled = false;

    #[ORM\Column]
    private \DateTimeImmutable $appliedAt;

    #[ORM\Column]
    private \DateTimeImmutable $charterAcceptedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $validatedAt = null;

    #[ORM\ManyToOne]
    private ?User $validatedBy = null;

    /** Reason of a refusal or of a withdrawal, shown to the candidate. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $rejectionReason = null;

    public function __construct(
        User $user,
        string $siret,
        VehicleType $vehicleType,
        int $radiusKm,
        string $basePostalCode,
        string $baseCity,
        GeoPoint $base,
        \DateTimeImmutable $appliedAt,
    ) {
        $this->user = $user;
        $this->siret = $siret;
        $this->appliedAt = $appliedAt;
        $this->charterAcceptedAt = $appliedAt;
        $this->setVehicleType($vehicleType);
        $this->setRadiusKm($radiusKm);
        $this->setBase($basePostalCode, $baseCity, $base);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getStatus(): CollectorStatus
    {
        return $this->status;
    }

    public function setStatus(CollectorStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getSiret(): string
    {
        return $this->siret;
    }

    public function getVehicleType(): VehicleType
    {
        return $this->vehicleType;
    }

    public function setVehicleType(VehicleType $vehicleType): static
    {
        $this->vehicleType = $vehicleType;

        return $this;
    }

    public function getRadiusKm(): int
    {
        return $this->radiusKm;
    }

    public function setRadiusKm(int $radiusKm): static
    {
        if (!\in_array($radiusKm, self::RADII_KM, true)) {
            throw new \InvalidArgumentException(\sprintf('%d km is not an allowed radius.', $radiusKm));
        }
        $this->radiusKm = $radiusKm;

        return $this;
    }

    public function getBasePostalCode(): string
    {
        return $this->basePostalCode;
    }

    public function getBaseCity(): string
    {
        return $this->baseCity;
    }

    public function getGeoPoint(): GeoPoint
    {
        return new GeoPoint((float) $this->baseLatitude, (float) $this->baseLongitude);
    }

    /** The city and its position always change together. */
    public function setBase(string $postalCode, string $city, GeoPoint $position): static
    {
        $this->basePostalCode = $postalCode;
        $this->baseCity = $city;
        ['latitude' => $this->baseLatitude, 'longitude' => $this->baseLongitude] = $position->toDecimalStrings();

        return $this;
    }

    public function getPaymentAccountId(): ?string
    {
        return $this->paymentAccountId;
    }

    public function attachPaymentAccount(string $accountId): static
    {
        if (null !== $this->paymentAccountId) {
            throw new \LogicException('The profile already has a payment account.');
        }
        $this->paymentAccountId = $accountId;

        return $this;
    }

    public function setPayoutsEnabled(bool $payoutsEnabled): static
    {
        $this->payoutsEnabled = $payoutsEnabled;

        return $this;
    }

    public function getPayoutAccountStatus(): PayoutAccountStatus
    {
        return match (true) {
            null === $this->paymentAccountId => PayoutAccountStatus::NotCreated,
            $this->payoutsEnabled => PayoutAccountStatus::Ready,
            default => PayoutAccountStatus::Incomplete,
        };
    }

    public function getAppliedAt(): \DateTimeImmutable
    {
        return $this->appliedAt;
    }

    public function getCharterAcceptedAt(): \DateTimeImmutable
    {
        return $this->charterAcceptedAt;
    }

    public function getValidatedAt(): ?\DateTimeImmutable
    {
        return $this->validatedAt;
    }

    public function getValidatedBy(): ?User
    {
        return $this->validatedBy;
    }

    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    public function approve(User $admin, \DateTimeImmutable $at): static
    {
        if (CollectorStatus::Pending !== $this->status) {
            throw new \LogicException('Only a pending profile can be approved.');
        }
        $this->status = CollectorStatus::Approved;
        $this->validatedAt = $at;
        $this->validatedBy = $admin;
        $this->rejectionReason = null;

        return $this;
    }

    /** Refuses a pending application, or withdraws an approval. */
    public function reject(string $reason): static
    {
        if (CollectorStatus::Rejected === $this->status) {
            throw new \LogicException('The profile is already rejected.');
        }
        $this->status = CollectorStatus::Rejected;
        $this->validatedAt = null;
        $this->validatedBy = null;
        $this->rejectionReason = $reason;

        return $this;
    }

    /** A rejected candidate applies again: the payment account is kept. */
    public function resubmit(
        string $siret,
        VehicleType $vehicleType,
        int $radiusKm,
        string $basePostalCode,
        string $baseCity,
        GeoPoint $base,
        \DateTimeImmutable $at,
    ): static {
        if (CollectorStatus::Rejected !== $this->status) {
            throw new \LogicException('Only a rejected profile can be resubmitted.');
        }
        $this->setRadiusKm($radiusKm);
        $this->setVehicleType($vehicleType);
        $this->setBase($basePostalCode, $baseCity, $base);
        $this->siret = $siret;
        $this->appliedAt = $at;
        $this->charterAcceptedAt = $at;
        $this->status = CollectorStatus::Pending;
        $this->rejectionReason = null;

        return $this;
    }
}
